<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\Tests\Migration\V2;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Ibexa\Core\Persistence\Legacy\Content\Gateway as ContentGateway;
use Ibexa\Core\Persistence\Legacy\Content\Type\Gateway as ContentTypeGateway;
use Netgen\RemoteMedia\API\Values\RemoteResource;
use Netgen\RemoteMedia\API\Values\RemoteResourceLocation;
use Netgen\RemoteMediaIbexa\API\Values\NgRemoteMediaContentLink;
use Netgen\RemoteMediaIbexa\IbexaVersion;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function dirname;
use function method_exists;
use function sys_get_temp_dir;

/**
 * Runs the migration on an in-memory SQLite database with the Netgen Remote Media 3 tables and the
 * Ibexa legacy storage columns the migration uses, named as in the installed Ibexa version.
 */
abstract class MigrationTestCase extends TestCase
{
    private const IBEXA_4_COLUMNS = [
        'field_definition_id' => 'contentclassattribute_id',
        'content_type_id' => 'contentclass_id',
        'status' => 'version',
    ];

    private const IBEXA_5_COLUMNS = [
        'field_definition_id' => 'content_type_field_definition_id',
        'content_type_id' => 'content_type_id',
        'status' => 'status',
    ];

    protected EntityManagerInterface $entityManager;

    protected Connection $connection;

    protected function setUp(): void
    {
        $coreMappings = dirname((string) (new ReflectionClass(RemoteResource::class))->getFileName(), 4) . '/bundle/Resources/config/doctrine';

        $config = ORMSetup::createConfiguration(true, sys_get_temp_dir());
        $config->setMetadataDriverImpl(
            new SimplifiedXmlDriver(
                [
                    $coreMappings => 'Netgen\RemoteMedia\API\Values',
                    dirname(__DIR__, 4) . '/bundle/Resources/config/doctrine' => 'Netgen\RemoteMediaIbexa\API\Values',
                ],
            ),
        );

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        // The Netgen Remote Media mapping sets the MySQL collation utf8mb4_bin on remote IDs, SQLite needs it defined
        // The PDO driver connection of DBAL 2 (Ibexa 4.6) extends PDO, DBAL 3 (Ibexa 5) returns PDO as the native connection
        $pdo = method_exists($this->connection, 'getNativeConnection')
            ? $this->connection->getNativeConnection()
            : $this->connection->getWrappedConnection();
        self::assertInstanceOf(PDO::class, $pdo);
        $pdo->sqliteCreateCollation('utf8mb4_bin', 'strcmp');

        $this->entityManager = new EntityManager($this->connection, $config);

        (new SchemaTool($this->entityManager))->createSchema(
            [
                $this->entityManager->getClassMetadata(RemoteResource::class),
                $this->entityManager->getClassMetadata(RemoteResourceLocation::class),
                $this->entityManager->getClassMetadata(NgRemoteMediaContentLink::class),
            ],
        );

        $columns = self::getColumns();

        $this->connection->executeStatement(
            'CREATE TABLE ' . ContentGateway::CONTENT_FIELD_TABLE . ' (id INTEGER NOT NULL, version INTEGER NOT NULL, '
            . 'contentobject_id INTEGER NOT NULL, ' . $columns['field_definition_id'] . ' INTEGER NOT NULL, '
            . 'data_type_string VARCHAR(50) NOT NULL, data_text TEXT, PRIMARY KEY (id, version))',
        );
        $this->connection->executeStatement(
            'CREATE TABLE ' . ContentTypeGateway::FIELD_DEFINITION_TABLE . ' (id INTEGER NOT NULL, ' . $columns['status'] . ' INTEGER NOT NULL, '
            . $columns['content_type_id'] . ' INTEGER NOT NULL, identifier VARCHAR(50) NOT NULL, '
            . 'data_type_string VARCHAR(50) NOT NULL, data_text5 TEXT)',
        );
        $this->connection->executeStatement(
            'CREATE TABLE ' . ContentTypeGateway::CONTENT_TYPE_TABLE . ' (id INTEGER NOT NULL, ' . $columns['status'] . ' INTEGER NOT NULL, '
            . 'identifier VARCHAR(50) NOT NULL)',
        );
    }

    protected function insertContentType(int $id, string $identifier): void
    {
        $this->connection->insert(
            ContentTypeGateway::CONTENT_TYPE_TABLE,
            ['id' => $id, self::getColumns()['status'] => 0, 'identifier' => $identifier],
        );
    }

    protected function insertFieldDefinition(int $id, int $contentTypeId, string $identifier, string $fieldType): void
    {
        $columns = self::getColumns();

        $this->connection->insert(
            ContentTypeGateway::FIELD_DEFINITION_TABLE,
            [
                'id' => $id,
                $columns['status'] => 0,
                $columns['content_type_id'] => $contentTypeId,
                'identifier' => $identifier,
                'data_type_string' => $fieldType,
            ],
        );
    }

    protected function insertField(int $id, int $version, int $contentId, int $fieldDefinitionId, string $fieldType, string $data): void
    {
        $this->connection->insert(
            ContentGateway::CONTENT_FIELD_TABLE,
            [
                'id' => $id,
                'version' => $version,
                'contentobject_id' => $contentId,
                self::getColumns()['field_definition_id'] => $fieldDefinitionId,
                'data_type_string' => $fieldType,
                'data_text' => $data,
            ],
        );
    }

    protected function insertResource(string $remoteId, ?string $altText, ?string $caption): void
    {
        $this->entityManager->persist(
            new RemoteResource(
                remoteId: $remoteId,
                type: RemoteResource::TYPE_IMAGE,
                url: 'https://res.cloudinary.com/demo/image/upload/' . $remoteId,
                md5: '',
                name: $remoteId,
                originalFilename: $remoteId,
                altText: $altText,
                caption: $caption,
            ),
        );

        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    /**
     * @return array<string, mixed>
     */
    protected function loadResource(string $remoteId): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT alt_text, caption FROM ngrm_remote_resource WHERE remote_id = ?',
            [$remoteId],
        );

        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return array{field_definition_id: string, content_type_id: string, status: string}
     */
    private static function getColumns(): array
    {
        return IbexaVersion::isIbexa5() ? self::IBEXA_5_COLUMNS : self::IBEXA_4_COLUMNS;
    }
}
