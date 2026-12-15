<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\Tests\FieldType\FieldStorage\Gateway;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Ibexa\Contracts\Core\Persistence\Content\Field;
use Ibexa\Contracts\Core\Persistence\Content\FieldValue;
use Ibexa\Contracts\Core\Persistence\Content\VersionInfo;
use Netgen\RemoteMedia\API\ProviderInterface;
use Netgen\RemoteMedia\API\Values\RemoteResource;
use Netgen\RemoteMedia\API\Values\RemoteResourceLocation;
use Netgen\RemoteMediaIbexa\API\Values\NgRemoteMediaContentLink;
use Netgen\RemoteMediaIbexa\Converter\Hash;
use Netgen\RemoteMediaIbexa\FieldType\FieldStorage\Gateway\DoctrineStorage;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

use function array_column;
use function array_intersect;
use function dirname;
use function method_exists;
use function sys_get_temp_dir;

#[CoversClass(DoctrineStorage::class)]
final class DoctrineStorageTest extends TestCase
{
    private Connection $connection;

    private EntityManager $entityManager;

    private DoctrineStorage $storage;

    protected function setUp(): void
    {
        $coreMappings = dirname((string) (new ReflectionClass(RemoteResource::class))->getFileName(), 4) . '/bundle/Resources/config/doctrine';

        $config = ORMSetup::createConfiguration(true, sys_get_temp_dir());
        $config->setMetadataDriverImpl(
            new SimplifiedXmlDriver(
                [
                    $coreMappings => 'Netgen\RemoteMedia\API\Values',
                    dirname(__DIR__, 5) . '/bundle/Resources/config/doctrine' => 'Netgen\RemoteMediaIbexa\API\Values',
                ],
            ),
        );

        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        // The Netgen Remote Media mapping sets the MySQL collation utf8mb4_bin on remote IDs, SQLite needs it defined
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

        foreach (['first', 'second', 'third'] as $remoteId) {
            $this->entityManager->persist(
                new RemoteResource(
                    remoteId: $remoteId,
                    type: RemoteResource::TYPE_IMAGE,
                    url: 'https://res.cloudinary.com/demo/image/upload/' . $remoteId,
                    md5: '',
                    name: $remoteId,
                    originalFilename: $remoteId,
                ),
            );
        }

        $this->entityManager->flush();

        $provider = $this->createMock(ProviderInterface::class);
        $provider
            ->method('loadByRemoteId')
            ->willReturnCallback(
                fn (string $remoteId): ?RemoteResource => $this->entityManager
                    ->getRepository(RemoteResource::class)
                    ->findOneBy(['remoteId' => $remoteId]),
            );

        $this->storage = new DoctrineStorage($this->entityManager, new Hash($provider));
    }

    public function testStoreAndLoadKeepTheOrderOfTheField(): void
    {
        $this->store(['second', 'first', 'third']);

        self::assertSame(['second', 'first', 'third'], $this->loadRemoteIds());
        self::assertSame([0, 1, 2], array_column($this->loadFieldData(), 'position'));
    }

    public function testStoreWithFewerItemsDeletesTheLinksAndLocationsLeftOver(): void
    {
        $this->store(['first', 'second', 'third']);
        $this->store(['third']);

        self::assertSame(['third'], $this->loadRemoteIds());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ngrm_remote_media_content_link'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ngrm_remote_resource_location'));
    }

    public function testStoreCreatesNewLocationsAlsoForStoredOnes(): void
    {
        $this->store(['first', 'second']);
        $storedIds = array_column($this->loadFieldData(), 'remote_resource_location_id');

        // The stored data with the location IDs, as the content service passes it on when a draft is created
        $field = $this->createField($this->loadFieldData());
        $this->storage->storeFieldData($this->createVersionInfo(2), $field);
        $this->entityManager->clear();

        $draftIds = array_column($this->loadFieldData(2), 'remote_resource_location_id');

        self::assertCount(2, $draftIds);
        self::assertSame([], array_intersect($storedIds, $draftIds));
        self::assertSame(['first', 'second'], $this->loadRemoteIds());
    }

    public function testStoreAcceptsASingleLocationHash(): void
    {
        $field = $this->createField(['remote_id' => 'second', 'source' => null, 'crop_settings' => 'a:0:{}']);

        $this->storage->storeFieldData($this->createVersionInfo(1), $field);
        $this->entityManager->clear();

        self::assertSame(['second'], $this->loadRemoteIds());
    }

    public function testDeleteFieldDataDeletesTheLocations(): void
    {
        $this->store(['first', 'second']);

        $this->storage->deleteFieldData($this->createVersionInfo(1), [42]);

        self::assertSame([], $this->loadRemoteIds());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ngrm_remote_resource_location'));
    }

    /**
     * @param string[] $remoteIds
     */
    private function store(array $remoteIds): void
    {
        $hashes = [];
        foreach ($remoteIds as $remoteId) {
            $hashes[] = ['remote_id' => $remoteId, 'source' => 'test', 'crop_settings' => 'a:0:{}'];
        }

        $this->storage->storeFieldData($this->createVersionInfo(1), $this->createField($hashes));
        $this->entityManager->clear();
    }

    /**
     * @return string[]
     */
    private function loadRemoteIds(int $versionNo = 1): array
    {
        return array_column($this->loadFieldData($versionNo), 'remote_id');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadFieldData(int $versionNo = 1): array
    {
        $field = $this->createField(null);
        $this->storage->getFieldData($this->createVersionInfo($versionNo), $field);

        $fieldData = [];
        foreach ($field->value->externalData ?? [] as $hash) {
            $location = $this->entityManager->find(RemoteResourceLocation::class, $hash['remote_resource_location_id']);
            self::assertInstanceOf(RemoteResourceLocation::class, $location);

            $fieldData[] = [...$hash, 'position' => $location->getPosition()];
        }

        return $fieldData;
    }

    private function createField(mixed $externalData): Field
    {
        return new Field(['id' => 42, 'value' => new FieldValue(['externalData' => $externalData])]);
    }

    private function createVersionInfo(int $versionNo): VersionInfo
    {
        return new VersionInfo(['versionNo' => $versionNo]);
    }
}
