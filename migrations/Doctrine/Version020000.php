<?php

declare(strict_types=1);

namespace Netgen\RemoteMediaIbexa\Migrations\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MySqlPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

use function class_exists;
use function sprintf;

/**
 * A field stores several locations per field version since 2.0, one link per location,
 * so the key on `field_id` and `version` of `ngrm_remote_media_content_link` is not unique anymore.
 *
 * The table is created by the migration `Version030002` of netgen/remote-media-bundle,
 * the `position` column of `ngrm_remote_resource_location` by its `Version040000`.
 */
final class Version020000 extends AbstractMigration
{
    private const CONTENT_LINK_TABLE = 'ngrm_remote_media_content_link';

    private const LOCATION_TABLE = 'ngrm_remote_resource_location';

    #[\Override]
    public function getDescription(): string
    {
        return 'Allow several remote resource locations per field version in ngrm_remote_media_content_link';
    }

    /**
     * The locations of existing links get position 0, they are the only item of their field.
     */
    #[\Override]
    public function up(Schema $schema): void
    {
        $this->abortIfNotMySql();
        $this->abortIfContentLinkTableIsMissing($schema);

        $this->abortIf(
            !$schema->hasTable(self::LOCATION_TABLE) || !$schema->getTable(self::LOCATION_TABLE)->hasColumn('position'),
            sprintf(
                'Column position of %s doesn\'t exist, run the migrations of netgen/remote-media-bundle 4.0 first.',
                self::LOCATION_TABLE,
            ),
        );

        $this->addSql(
            <<<'EOT'
            ALTER TABLE ngrm_remote_media_content_link DROP INDEX field_id_version_idx, ADD INDEX field_id_version_idx (field_id, version)
            EOT
        );

        $this->addSql(
            <<<'EOT'
            UPDATE ngrm_remote_resource_location l INNER JOIN ngrm_remote_media_content_link c ON c.remote_resource_location_id = l.id SET l.position = 0 WHERE l.position IS NULL
            EOT
        );
    }

    /**
     * The unique key can't be restored while a field version has several links, so the migration
     * aborts before anything is changed. The positions are kept.
     */
    #[\Override]
    public function down(Schema $schema): void
    {
        $this->abortIfNotMySql();
        $this->abortIfContentLinkTableIsMissing($schema);

        $count = (int) $this->connection->fetchOne(
            <<<'EOT'
            SELECT COUNT(*) FROM (SELECT 1 FROM ngrm_remote_media_content_link GROUP BY field_id, version HAVING COUNT(*) > 1) d
            EOT
        );

        $this->abortIf(
            $count > 0,
            sprintf(
                '%d field versions have more than one remote resource in %s, remove the extra ones before reverting, nothing is changed.',
                $count,
                self::CONTENT_LINK_TABLE,
            ),
        );

        $this->addSql(
            <<<'EOT'
            ALTER TABLE ngrm_remote_media_content_link DROP INDEX field_id_version_idx, ADD UNIQUE INDEX field_id_version_idx (field_id, version)
            EOT
        );
    }

    /**
     * `AbstractMySQLPlatform` covers MySQL and MariaDB in DBAL 3 (Ibexa 5.0). DBAL 2 (Ibexa 4.6)
     * has no `AbstractMySQLPlatform`, there all MySQL and MariaDB platforms extend `MySqlPlatform`.
     */
    private function abortIfNotMySql(): void
    {
        $platform = $this->connection->getDatabasePlatform();

        $this->abortIf(
            class_exists(AbstractMySQLPlatform::class)
                ? !$platform instanceof AbstractMySQLPlatform
                : !$platform instanceof MySqlPlatform,
            'Migration can only be executed safely on MySQL.',
        );
    }

    private function abortIfContentLinkTableIsMissing(Schema $schema): void
    {
        $this->abortIf(
            !$schema->hasTable(self::CONTENT_LINK_TABLE),
            sprintf(
                'Table %s doesn\'t exist, run the migrations of netgen/remote-media-bundle first.',
                self::CONTENT_LINK_TABLE,
            ),
        );
    }
}
