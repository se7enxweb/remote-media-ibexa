<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\Tests\Migrations\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Exception\AbortMigration;
use Netgen\RemoteMediaIbexa\Migrations\Doctrine\Version020000;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

use function array_map;

/**
 * The migration runs on MySQL only, which the tests have no access to, so
 * this checks the statements it plans and when it refuses to run.
 */
#[CoversClass(Version020000::class)]
final class Version020000Test extends TestCase
{
    public function testUpMakesTheFieldVersionKeyNonUniqueAndSetsThePositions(): void
    {
        $migration = $this->createMigration(MySQL80Platform::class, 0);

        $migration->up($this->createSchema());

        self::assertSame(
            [
                'ALTER TABLE ngrm_remote_media_content_link DROP INDEX field_id_version_idx, ADD INDEX field_id_version_idx (field_id, version)',
                'UPDATE ngrm_remote_resource_location l INNER JOIN ngrm_remote_media_content_link c ON c.remote_resource_location_id = l.id SET l.position = 0 WHERE l.position IS NULL',
            ],
            $this->plannedStatements($migration),
        );
    }

    public function testUpAbortsWithoutTheContentLinkTable(): void
    {
        $migration = $this->createMigration(MySQL80Platform::class, 0);

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('Table ngrm_remote_media_content_link doesn\'t exist, run the migrations of netgen/remote-media-bundle first.');

        $migration->up($this->createSchema(contentLinkTable: false));
    }

    public function testUpAbortsWithoutThePositionColumn(): void
    {
        $migration = $this->createMigration(MySQL80Platform::class, 0);

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('Column position of ngrm_remote_resource_location doesn\'t exist, run the migrations of netgen/remote-media-bundle 4.0 first.');

        $migration->up($this->createSchema(positionColumn: false));
    }

    public function testDownRestoresTheUniqueKey(): void
    {
        $migration = $this->createMigration(MySQL80Platform::class, 0);

        $migration->down($this->createSchema());

        self::assertSame(
            ['ALTER TABLE ngrm_remote_media_content_link DROP INDEX field_id_version_idx, ADD UNIQUE INDEX field_id_version_idx (field_id, version)'],
            $this->plannedStatements($migration),
        );
    }

    public function testDownAbortsWhenAFieldVersionHasSeveralLinks(): void
    {
        $migration = $this->createMigration(MySQL80Platform::class, 3);

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('3 field versions have more than one remote resource in ngrm_remote_media_content_link, remove the extra ones before reverting, nothing is changed.');

        $migration->down($this->createSchema());
    }

    #[DataProvider('directionDataProvider')]
    public function testOtherPlatformsAreRefused(bool $up): void
    {
        $migration = $this->createMigration(AbstractPlatform::class, 0);

        $this->expectException(AbortMigration::class);
        $this->expectExceptionMessage('Migration can only be executed safely on MySQL.');

        $up ? $migration->up($this->createSchema()) : $migration->down($this->createSchema());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function directionDataProvider(): iterable
    {
        yield 'up' => [true];

        yield 'down' => [false];
    }

    /**
     * The platform classes exist in DBAL 2 and 3.
     *
     * @param class-string<AbstractPlatform> $platformClass
     */
    private function createMigration(string $platformClass, int $duplicateCount): Version020000
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($this->createMock($platformClass));
        $connection->method('fetchOne')->willReturn((string) $duplicateCount);

        return new Version020000($connection, new NullLogger());
    }

    private function createSchema(bool $contentLinkTable = true, bool $positionColumn = true): Schema
    {
        $schema = new Schema();

        $location = $schema->createTable('ngrm_remote_resource_location');
        $location->addColumn('id', 'integer');

        if ($positionColumn) {
            $location->addColumn('position', 'integer', ['notnull' => false]);
        }

        if ($contentLinkTable) {
            $schema->createTable('ngrm_remote_media_content_link')->addColumn('id', 'integer');
        }

        return $schema;
    }

    /**
     * @return string[]
     */
    private function plannedStatements(Version020000 $migration): array
    {
        return array_map(
            static fn (object $query): string => $query->getStatement(),
            $migration->getSql(),
        );
    }
}
