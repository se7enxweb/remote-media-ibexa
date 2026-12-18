<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\FieldType\FieldStorage\Gateway;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectRepository;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Netgen\RemoteMedia\API\Values\RemoteResourceLocation;
use Netgen\RemoteMedia\Form\DataTransformer\RemoteMediaCollectionTransformer;
use Netgen\RemoteMediaIbexa\API\Values\NgRemoteMediaContentLink;
use Netgen\RemoteMediaIbexa\Converter\Hash as HashConverter;
use Netgen\RemoteMediaIbexa\FieldType\FieldStorage\Gateway;

use function array_is_list;
use function array_map;
use function array_slice;
use function count;
use function is_array;
use function spl_object_id;

/**
 * Stores a field value as one content link per remote resource location.
 *
 * The external data of the field is a list of location hashes, in the order of the field. Every store creates
 * the locations anew from the hashes, so versions, translations and copies never share a location. The links
 * of the field version are reused in their order, the location a link no longer points to is deleted with it
 * (orphan removal).
 */
class DoctrineStorage extends Gateway
{
    /**
     * @var ObjectRepository<NgRemoteMediaContentLink>
     */
    private readonly ObjectRepository $repository;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly HashConverter $hashConverter,
    ) {
        $this->repository = $this->entityManager->getRepository(NgRemoteMediaContentLink::class);
    }

    public function storeFieldData(VersionInfo $versionInfo, Field $field): ?bool
    {
        $remoteResourceLocations = $this->buildLocations($field->value->externalData);
        $contentLinks = $this->loadContentLinks($field->id, $versionInfo->versionNo);

        foreach ($remoteResourceLocations as $position => $remoteResourceLocation) {
            $remoteResourceLocation->setPosition($position);

            $contentLink = $contentLinks[$position] ?? new NgRemoteMediaContentLink(
                fieldId: $field->id,
                version: $versionInfo->versionNo,
                remoteResourceLocation: $remoteResourceLocation,
            );

            $contentLink->remoteResourceLocation = $remoteResourceLocation;

            $this->entityManager->persist($contentLink);
        }

        foreach (array_slice($contentLinks, count($remoteResourceLocations)) as $contentLink) {
            $this->entityManager->remove($contentLink);
        }

        $this->entityManager->flush();

        return count($remoteResourceLocations) > 0 ? true : null;
    }

    public function getFieldData(VersionInfo $versionInfo, Field $field): void
    {
        $contentLinks = $this->loadContentLinks($field->id, $versionInfo->versionNo);

        if (count($contentLinks) === 0) {
            return;
        }

        $field->value->externalData = array_map(
            fn (NgRemoteMediaContentLink $contentLink): array => [
                ...$this->hashConverter->remoteResourceLocationToHash($contentLink->remoteResourceLocation),
                'remote_resource_location_id' => $contentLink->remoteResourceLocation->getId(),
            ],
            $contentLinks,
        );
    }

    public function deleteFieldData(VersionInfo $versionInfo, array $fieldIds): void
    {
        $contentLinks = $this->repository->findBy([
            'fieldId' => $fieldIds,
            'version' => $versionInfo->versionNo,
        ]);

        foreach ($contentLinks as $contentLink) {
            $this->entityManager->remove($contentLink);
        }

        $this->entityManager->flush();
    }

    /**
     * Returns the links of the field version in the order of their locations.
     *
     * @return list<NgRemoteMediaContentLink>
     */
    private function loadContentLinks(int $fieldId, int $versionNo): array
    {
        $contentLinks = [];
        $remoteResourceLocations = [];
        foreach ($this->repository->findBy(['fieldId' => $fieldId, 'version' => $versionNo]) as $contentLink) {
            $contentLinks[spl_object_id($contentLink->remoteResourceLocation)] = $contentLink;
            $remoteResourceLocations[] = $contentLink->remoteResourceLocation;
        }

        $sortedLinks = [];
        foreach (RemoteMediaCollectionTransformer::sortByPosition($remoteResourceLocations) as $remoteResourceLocation) {
            $sortedLinks[] = $contentLinks[spl_object_id($remoteResourceLocation)];
        }

        return $sortedLinks;
    }

    /**
     * The external data is a list of location hashes. A single location hash is accepted as a list with one
     * item, field data is stored like this before the field is saved again in 2.0.
     *
     * @return list<RemoteResourceLocation>
     */
    private function buildLocations(mixed $externalData): array
    {
        if (!is_array($externalData) || count($externalData) === 0) {
            return [];
        }

        $remoteResourceLocations = [];
        foreach (array_is_list($externalData) ? $externalData : [$externalData] as $hash) {
            if (!is_array($hash)) {
                continue;
            }

            // The locations are always created anew, also if the hash comes from a stored location
            unset($hash['remote_resource_location_id']);

            $remoteResourceLocation = $this->hashConverter->remoteResourceLocationFromHash($hash);

            if ($remoteResourceLocation instanceof RemoteResourceLocation) {
                $remoteResourceLocations[] = $remoteResourceLocation;
            }
        }

        return $remoteResourceLocations;
    }
}
