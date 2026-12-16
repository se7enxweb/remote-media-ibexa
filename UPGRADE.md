# Netgen Remote Media & Ibexa CMS integration upgrade instructions

## Upgrade from 1.1 to 2.0

Version 2.0 requires Netgen Remote Media 4 and supports Ibexa DXP 4.6 and 5.0. A field can hold several remote resources. See [CHANGELOG](CHANGELOG.md) for the full list of changes.

Follow the [Netgen Remote Media upgrade instructions](https://github.com/netgen/NetgenRemoteMediaBundle/blob/4.0/docs/UPGRADE.md) ("Upgrade from 3.1 to 4.0") too.

### Upgrade `composer.json`

* The package requires PHP 8.3+, `netgen/remote-media-bundle` `^4.0` and Ibexa DXP `^4.6.20 || ^5.0`:

    ```
    composer require netgen/remote-media-ibexa:^2.0
    ```

### Database

* This bundle now ships its own Doctrine migrations, with their own version table `ngrm_ibexa_migration_versions` (see [INSTALL.md](INSTALL.md#database)). Run the migrations of `netgen/remote-media-bundle` first, then the ones of this bundle:

    ```
    php bin/console doctrine:migrations:migrate --configuration=vendor/netgen/remote-media-bundle/migrations/doctrine.yaml
    php bin/console doctrine:migrations:migrate --configuration=vendor/netgen/remote-media-ibexa/migrations/doctrine.yaml
    ```

* Add the second command wherever the first one already runs, for example in your deployment or in the Composer scripts.
* `Version020000` removes the unique key on `field_id` and `version` of `ngrm_remote_media_content_link`, so a field can have several locations. It also sets position `0` on the locations of existing fields.
* It needs the `position` column added by `Version040000` of `netgen/remote-media-bundle`. Without it, the migration stops and changes nothing.
* Its `down()` method restores the unique key. It refuses to run while any field version has more than one location, and reports how many do. Remove the extra locations first. The positions are kept.

* Reindex the content, the search fields of the field type changed (see below):

    ```
    php bin/console ibexa:reindex
    ```

### Field definitions

* The new `uploadLimit` setting is the highest number of resources in the field, empty for no limit. Existing field definitions have the limit `1`, so they keep accepting one resource. Raise it in the content type to allow more.

### Templates and code

* `Value::$remoteResourceLocation` is replaced by `Value::$remoteResourceLocations`, the list of the locations in the order of the field. Replace `field.value.remoteResourceLocation` in templates with a loop, or take the first item:

    ```twig
    {% for location in field.value.remoteResourceLocations %}
        {{ ngrm_remote_resource_location_html_tag(location) }}
    {% endfor %}

    {% set location = field.value.remoteResourceLocations|first %}
    ```

* The standard and admin field templates render all resources of the field. Update your overrides of `@ibexadesign/ngremotemedia/field_view.html.twig` in the same way.
* `new Value($location)` becomes `new Value([$location])`. A `RemoteResourceLocation` or a list of them is still accepted as input value when creating or updating content.
* The hash of the field value (REST, `ibexa/migrations` etc.) is a list of location hashes. A single location hash as in 1.x is still accepted as a list with one item, `toHash()` always returns a list.
* Search fields other than `value` contain the values of all resources and are multi-valued (`MultipleStringField`, `remoteresourceid` is a `MultipleIntegerField`). `value`, the default match and sort field, is the ID of the first location.
* If you created `FieldValueFormMapper` or `EditorConfiguration` yourself, pass `@security.authorization_checker` (and `@security.token_storage` to `EditorConfiguration`) instead of `@security.helper`.

### Ibexa DXP 5.0

* The RichText toolbar button is prepended under `fieldtypes.ibexa_richtext`. Configure the button under `ibexa_richtext` too, see [RICHTEXT.md](RICHTEXT.md).
* Rebuild the RichText editor with `php bin/console ibexa:encore:compile --frontend-configs-name richtext`.
* The admin UI components are Twig components (`ibexa.twig.component`), they are rendered by Ibexa 4.6.20+ and 5.0.

## Upgrade from 1.0 to 1.1

Version 1.1 adds remote media to the RichText field, see [RICHTEXT.md](RICHTEXT.md) and [CHANGELOG](CHANGELOG.md).

### Upgrade `composer.json`

* The package requires `netgen/remote-media-bundle` `^3.3` (the CKEditor 5 plugin), `ibexa/fieldtype-richtext` `^4.4` and `symfony/polyfill-mbstring` `^1.31`:

    ```
    composer require netgen/remote-media-ibexa:^1.1
    ```

### Database

* Run the migrations of `netgen/remote-media-bundle`, 3.1 adds columns to `ngrm_remote_resource_location`:

    ```
    php bin/console doctrine:migrations:migrate --configuration=vendor/netgen/remote-media-bundle/migrations/doctrine.yaml
    ```

* Netgen Remote Media 2 data which was left in the database when upgrading to 1.0 can now be migrated with the `netgen:remote_media:ibexa:migrate_v2_to_v3` command, see [MIGRATION.md](MIGRATION.md).

### Assets

* Clear the cache, so the Encore configuration of the bundle is picked up, and rebuild the `richtext` Encore build, which now contains the CKEditor plugin:

    ```
    php bin/console cache:clear
    php bin/console ibexa:encore:compile --config-name richtext
    ```

### Configuration

* The new `netgen_remote_media_ibexa` semantic configuration is optional, the defaults are listed in [RICHTEXT.md](RICHTEXT.md#configuration). Set `variation_group` in the `default` scope, so the editor and the site use the same variations.
* The `ngremotemedia` custom tag and the toolbar button are prepended by the bundle, remove `ngremotemedia` custom tag configuration left over from 2.x.

### Templates

* `is_granted('ibexa:ngrm:read_protected')` in the field templates is replaced by `ngrm_ibexa_can_read_protected()`. Update your overrides of `@ibexadesign/ngremotemedia/field_view.html.twig` in the same way if your project has no voter for `ibexa:module:function` strings.

## Upgrade from netgen/remote-media-bundle 2.x

Version 1.0 of `netgen/remote-media-ibexa` is the successor of the eZ Platform 2.x integration that was a part of `netgen/remote-media-bundle` 2.x. It targets Ibexa CMS 4.4+ and Netgen Remote Media 3.x. See [CHANGELOG](CHANGELOG.md) for the full list of changes.

The core bundle changed too, see the `netgen/remote-media-bundle` [CHANGELOG](https://github.com/netgen/NetgenRemoteMediaBundle/blob/3.0.1/docs/CHANGELOG.md) (3.0.0 section) and [UPGRADE](https://github.com/netgen/NetgenRemoteMediaBundle/blob/3.0.1/docs/UPGRADE.md) ("Upgrade from 2.0 to 3.0").

### Upgrade `composer.json`

* Upgrade the project to Ibexa CMS 4.4+ (PHP 8.1+) first, the package requires `ibexa/core` and `ibexa/admin-ui` `^4.4`.
* Require the package, Composer installs `netgen/remote-media-bundle` as its dependency:

    ```
    composer require netgen/remote-media-ibexa:^1.0
    ```

* The legacy bridge extension from `bundle/ezpublish_legacy/ngremotemedia` is not shipped anymore, remove it from your legacy setup.

### Bundles

* Activate the bundles in `config/bundles.php`, the Ibexa bundle has to be activated after the Netgen Remote Media bundle:

    ```php
    Netgen\Bundle\RemoteMediaBundle\NetgenRemoteMediaBundle::class => ['all' => true],
    Netgen\Bundle\RemoteMediaIbexaBundle\NetgenRemoteMediaIbexaBundle::class => ['all' => true],
    ```


### Routing and configuration

* Remove the eZ admin routes (`netgen_remote_media_ezadmin_*`) and import the Netgen Remote Media routing file instead:

    ```yaml
    netgen_remote_media:
        resource: "@NetgenRemoteMediaBundle/Resources/config/routing.yml"
    ```

* Move the `ezpublish` configuration to `ibexa`. The Ibexa bundle prepends the field templates (`system.default.field_templates`, content edit `form_templates` for `admin_group`), the `ibexa_admin` image variations and the Doctrine mapping, so remove the 2.x entries for `@NetgenRemoteMedia/ezadminui/...` templates, the `ezrichtext` custom tag and the `alloy_editor` plugin.
* Run `php bin/console assets:install` again and rebuild the Ibexa admin UI assets, the bundle registers its styles through `bundle/Resources/encore/ibexa.config.manager.js`.
* Assign the new policies `ngrm / read_protected` and `ngrm / upload` to the roles which should see protected resources and upload files. Without them users cannot upload and see protected resources only as a pixelated preview.

### Database

* The field data is not stored in the `ngremotemedia_field_link` table anymore. The new table `ngrm_remote_media_content_link` references the `ngrm_remote_resource_location` table of Netgen Remote Media.
* This package ships no migrations. The `ngrm_remote_media_content_link` table is created by the Doctrine migration `Version030002` of `netgen/remote-media-bundle`.
* All Netgen Remote Media packages share the migrations of `netgen/remote-media-bundle` and the version table `ngrm_migration_versions`. One command then updates the database of every installed package, and the table is always created after `ngrm_remote_resource_location`, which it references.
* Run the migrations of `netgen/remote-media-bundle` after the update:

    ```
    php bin/console doctrine:migrations:migrate --configuration=vendor/netgen/remote-media-bundle/migrations/doctrine.yaml
    ```

* Netgen Remote Media 2 data (field values and RichText custom tags) is migrated by the `netgen:remote_media:ibexa:migrate_v2_to_v3` command of 1.1, see [MIGRATION.md](MIGRATION.md).

### Breaking changes

* `Netgen\Bundle\RemoteMediaBundle\Core\FieldType\RemoteMedia\Value` has been removed. Use `Netgen\RemoteMediaIbexa\FieldType\Value` (`remoteResourceLocation`).
* `Netgen\Bundle\RemoteMediaBundle\Core\FieldType\RemoteMedia\Variation` has been removed. Use `Netgen\RemoteMedia\API\Values\RemoteResourceVariation`.
* `Netgen\Bundle\RemoteMediaBundle\Core\FieldType\RemoteMedia\Type` has been moved. Use `Netgen\RemoteMediaIbexa\FieldType\Type`.
* `InputValue`, `AdminInputValue` and `UpdateFieldHelper` have been removed. Pass a `Netgen\RemoteMedia\API\Values\RemoteResourceLocation` (or a `Netgen\RemoteMediaIbexa\FieldType\Value`) when creating content.
* `RemoteMediaStorage` and `RemoteMediaStorage\Gateway\LegacyStorage` have been removed. Use `Netgen\RemoteMediaIbexa\FieldType\FieldStorage` and `FieldStorage\Gateway\DoctrineStorage`.
* `Core\Persistence\Legacy\Content\FieldValue\Converter\RemoteMediaConverter` has been removed. Use `Netgen\RemoteMediaIbexa\Persistence\Legacy\FieldValueConverter`.
* `Core\FieldType\RemoteMedia\SearchField` has been removed. Use `Netgen\RemoteMediaIbexa\FieldType\SearchFields`, which indexes `value` (the ID of the resource location) and other properties of the resource, update the search index.
* `RemoteMediaFieldType` and `Core\FieldType\RemoteMedia\FormMapper` form classes have been removed. Use `Netgen\Bundle\RemoteMediaIbexaBundle\Form\Field\FieldValueFormMapper` and `Form\FieldDefinition\FormMapper`.
* The `RemoteMediaFieldLink` entity and the `ngremotemedia_field_link` table have been removed. Use `Netgen\RemoteMediaIbexa\API\Values\NgRemoteMediaContentLink` and the `ngrm_remote_media_content_link` table.
* Services `ezpublish.fieldType.ngremotemedia*`, `ezpublish.ezadminui.form.ngremotemedia_field_type` and `netgen_remote_media.admin.field_update.helper` have been removed. The services are now registered by class name (for example `Netgen\RemoteMediaIbexa\FieldType\Type`).
* The legacy bridge extension, the `ezrichtext` custom tag `ngremotemedia`, the AlloyEditor plugin and the XmlText converter have been removed. The rich text integration is not available in 1.0.0.
* The eZ admin UI controllers have been removed.
* Commands `netgen:ngremotemedia:add:data`, `netgen:ngremotemedia:add:field`, `netgen:ngremotemedia:migrate:ezimage` and `netgen:ngremotemedia:refresh:ez_fields` have been removed. There are no replacements in 1.0.0.

### Templates and Twig

* The `ngremotemedia` field template is `@ibexadesign/ngremotemedia/field_view.html.twig` (registered through `field_templates`), replace the override of `NetgenRemoteMediaBundle::ngremotemedia_content_field.html.twig`.
* Parameters `format` (use `alias` or `variation`), `alt_text`, `title`, `dimensions`, `link_href`, `link_target`, `link_class` and `link_title` of the field template have been removed. The template now accepts `alias` (or `variation`), `raw_variation`, `html_attributes`, `force_video` and `use_thumbnail`.
* `field.value.resourceId`, `field.value.variations` and other properties of the 2.x value are not available. Use `field.value.remoteResourceLocation` and `field.value.remoteResourceLocation.remoteResource`.
* `ngrm_ibexa_admin_preview_html_tag` is a new Twig function for the admin UI preview.

### Deprecations

There are no deprecations in Netgen Remote Media & Ibexa CMS integration 1.0.
