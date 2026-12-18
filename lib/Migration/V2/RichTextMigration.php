<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\Migration\V2;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use DOMDocument;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\FieldTypeRichText\RichText\ValidatorInterface;
use Ibexa\Core\Persistence\Legacy\Content\Gateway as ContentGateway;
use Netgen\RemoteMedia\API\Values\RemoteResourceLocation;
use Netgen\RemoteMediaIbexa\IbexaVersion;
use Throwable;

use function array_diff;
use function array_key_last;
use function array_keys;
use function array_merge;
use function array_search;
use function count;
use function implode;
use function preg_replace;
use function serialize;
use function sprintf;

use const LIBXML_NONET;

/**
 * Migrates "ngremotemedia" custom tags of Netgen Remote Media 2 in RichText fields: a remote resource location
 * is created for every tag, and the tag is converted to the Netgen Remote Media 3 format, see RichTextConverter.
 *
 * Resources which aren't stored yet (not used in any field) are loaded from the remote.
 */
final class RichTextMigration
{
    /**
     * IDs of locations created during the run, by field ID, remote ID, crop settings and caption override, so
     * versions of a field share the location of the same tag. The editor works on copies of the locations it
     * loads, so a shared location is never changed by editing one of the versions.
     *
     * @var array<string, int>
     */
    private array $locationIds = [];

    /**
     * Reasons, by remote ID, why resources couldn't be stored from the remote during the run, so they aren't
     * requested again.
     *
     * @var array<string, string>
     */
    private array $resourceFailures = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ResourceRegistry $resourceRegistry,
        private readonly ValueMapper $valueMapper,
        private readonly RichTextConverter $converter,
        private readonly ValidatorInterface $docBookValidator,
        private readonly ValidatorInterface $customTemplateValidator,
        private readonly ConfigResolverInterface $configResolver,
    ) {}

    public function countFields(): int
    {
        return (int) $this->fetchOne($this->createFieldsQuery()->select('COUNT(*)'));
    }

    /**
     * @param callable(int): void $progress called after each batch, with the number of processed fields
     */
    public function migrate(int $batchSize, callable $progress): Report
    {
        $report = new Report();
        $this->resourceRegistry->load();
        $this->locationIds = [];
        $this->resourceFailures = [];

        $lastId = 0;
        $lastVersion = 0;

        do {
            $rows = $this->loadFields($lastId, $lastVersion, $batchSize);

            if (count($rows) === 0) {
                break;
            }

            $lastRow = $rows[array_key_last($rows)];
            $lastId = (int) $lastRow['id'];
            $lastVersion = (int) $lastRow['version'];

            $this->migrateBatch($rows, $report);
            $progress(count($rows));
        } while (count($rows) === $batchSize);

        return $report;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function migrateBatch(array $rows, Report $report): void
    {
        $fields = [];
        $remoteIds = [];

        foreach ($rows as $row) {
            $document = new DOMDocument();
            $xml = (string) ($row['data_text'] ?? '');

            if ($xml === '' || !@$document->loadXML($xml, LIBXML_NONET)) {
                $report->warnings[] = sprintf('%s: invalid XML', $this->describe($row));

                continue;
            }

            $tags = $this->converter->findTags($document);

            if (count($tags) === 0) {
                ++$report->skipped;

                continue;
            }

            foreach ($tags as $tag) {
                if ($tag->getResourceId() !== '') {
                    $remoteIds[] = $this->getRemoteId($tag);
                }
            }

            $fields[] = [$row, $document];
        }

        $remoteIds = array_diff($remoteIds, array_keys($this->resourceFailures));

        foreach ($this->resourceRegistry->storeFromRemote($remoteIds) as $remoteId => $reason) {
            $this->resourceFailures[$remoteId] = $reason->getMessage();
        }

        $this->entityManager->clear();

        foreach ($fields as [$row, $document]) {
            $this->migrateField($row, $document, $report);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function migrateField(array $row, DOMDocument $document, Report $report): void
    {
        $connection = $this->getConnection();
        $errorsBefore = $this->validate($document);
        $createdLocations = [];

        $connection->beginTransaction();

        try {
            $conversion = $this->converter->convert(
                $document,
                function (RichTextTag $tag) use ($row, &$createdLocations): int|string {
                    return $this->resolveLocationId($tag, (int) $row['id'], $createdLocations);
                },
            );

            $newErrors = $this->diffErrors($errorsBefore, $this->validate($document));

            if ($conversion->converted === 0 || count($newErrors) > 0) {
                $connection->rollBack();

                foreach ($createdLocations as $key) {
                    unset($this->locationIds[$key]);
                }

                if (count($newErrors) > 0) {
                    $report->warnings[] = sprintf('%s: not migrated, the result is invalid: %s', $this->describe($row), implode('; ', $newErrors));
                    $this->addLeftTags($report, $row, ['all tags, the converted field would be invalid (see the warnings)']);
                } else {
                    $this->addLeftTags($report, $row, $conversion->left);
                }

                return;
            }

            $connection->update(
                ContentGateway::CONTENT_FIELD_TABLE,
                ['data_text' => $document->saveXML()],
                ['id' => (int) $row['id'], 'version' => (int) $row['version']],
            );

            $connection->commit();
        } catch (Throwable $t) {
            $connection->rollBack();

            throw $t;
        } finally {
            $this->entityManager->clear();
        }

        ++$report->migrated;

        $this->addLeftTags($report, $row, $conversion->left);
    }

    /**
     * @param array<string, mixed> $row
     * @param string[] $reasons
     */
    private function addLeftTags(Report $report, array $row, array $reasons): void
    {
        foreach ($reasons as $reason) {
            $report->leftTags[(int) $row['contentobject_id']][] = sprintf('field %d, version %d: %s', $row['id'], $row['version'], $reason);
        }
    }

    /**
     * @param string[] $createdLocations
     *
     * @return int|string the location ID, or the reason why the tag can't be converted
     */
    private function resolveLocationId(RichTextTag $tag, int $fieldId, array &$createdLocations): int|string
    {
        $remoteId = $this->getRemoteId($tag);
        $resource = $this->resourceRegistry->get($remoteId);

        if ($resource === null) {
            return $this->resourceFailures[$remoteId] ?? sprintf('Resource "%s" doesn\'t exist on the remote', $remoteId);
        }

        $cropSettings = $this->valueMapper->toCropSettings($tag->getCoords());
        // Netgen Remote Media 2 never stored RichText captions on Cloudinary, so they are kept on the location
        $captionOverride = $this->valueMapper->toOverride($tag->getCaption(), $this->resourceRegistry->getCaption($remoteId));
        $key = $fieldId . '|' . $remoteId . '|' . serialize([$cropSettings, $captionOverride]);

        if (!isset($this->locationIds[$key])) {
            $location = new RemoteResourceLocation(
                $resource,
                (string) $this->configResolver->getParameter('richtext.location_source', 'netgen_remote_media_ibexa'),
                $cropSettings,
                captionOverride: $captionOverride,
            );

            $this->entityManager->persist($location);
            $this->entityManager->flush();

            $this->locationIds[$key] = (int) $location->getId();
            $createdLocations[] = $key;
        }

        return $this->locationIds[$key];
    }

    private function getRemoteId(RichTextTag $tag): string
    {
        // Netgen Remote Media 2 RichText supported only uploaded (public) resources
        return $this->valueMapper->toRemoteId('upload', $tag->getResourceType(), $tag->getResourceId());
    }

    /**
     * @return string[]
     */
    private function validate(DOMDocument $document): array
    {
        $errors = array_merge(
            $this->docBookValidator->validateDocument($document),
            $this->customTemplateValidator->validateDocument($document),
        );

        // Positions of errors change with the document, they are not compared
        foreach ($errors as $index => $error) {
            $errors[$index] = (string) preg_replace('/^(\w+) in \d+:\d+: /', '$1: ', $error);
        }

        return $errors;
    }

    /**
     * Errors in $after which are not in $before, as many times as they are more often in $after.
     *
     * @param string[] $before
     * @param string[] $after
     *
     * @return string[]
     */
    private function diffErrors(array $before, array $after): array
    {
        $newErrors = [];

        foreach ($after as $error) {
            $index = array_search($error, $before, true);

            if ($index === false) {
                $newErrors[] = $error;

                continue;
            }

            unset($before[$index]);
        }

        return $newErrors;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadFields(int $lastId, int $lastVersion, int $limit): array
    {
        $query = $this->createFieldsQuery()
            ->select('f.id, f.version, f.contentobject_id, f.data_text')
            ->andWhere('f.id > :last_id OR (f.id = :last_id AND f.version > :last_version)')
            ->orderBy('f.id')
            ->addOrderBy('f.version')
            ->setMaxResults($limit)
            ->setParameter('last_id', $lastId, ParameterType::INTEGER)
            ->setParameter('last_version', $lastVersion, ParameterType::INTEGER);

        return $this->fetchAll($query);
    }

    private function createFieldsQuery(): QueryBuilder
    {
        return $this->getConnection()->createQueryBuilder()
            ->from(ContentGateway::CONTENT_FIELD_TABLE, 'f')
            ->where('f.data_type_string IN (:field_types)')
            ->andWhere('f.data_text LIKE :tag')
            ->setParameter('field_types', IbexaVersion::RICHTEXT_FIELD_TYPES, Connection::PARAM_STR_ARRAY)
            ->setParameter('tag', '%name="ngremotemedia"%');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function describe(array $row): string
    {
        return sprintf('Content %d, field %d, version %d', $row['contentobject_id'], $row['id'], $row['version']);
    }

    /**
     * QueryBuilder::executeQuery() needs DBAL 3, Ibexa 4 uses DBAL 2.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fetchAll(QueryBuilder $query): array
    {
        return $this->getConnection()->fetchAllAssociative($query->getSQL(), $query->getParameters(), $query->getParameterTypes());
    }

    private function fetchOne(QueryBuilder $query): mixed
    {
        return $this->getConnection()->fetchOne($query->getSQL(), $query->getParameters(), $query->getParameterTypes());
    }

    private function getConnection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
