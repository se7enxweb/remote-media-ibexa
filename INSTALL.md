# Netgen Remote Media & Ibexa CMS integration installation instructions

## Use Composer to install the integration

Run the following command to install Netgen Remote Media & Ibexa CMS integration:

```
composer require netgen/remote-media-ibexa
```

## Activate the bundle

Activate the bundle in your kernel class. Make sure it is activated after Netgen Remote Media bundle:

```
...
...

$bundles[] = new Netgen\Bundle\RemoteMediaIbexaBundle\NetgenRemoteMediaIbexaBundle();

return $bundles;
```

## Configure Netgen Remote Media

This bundle will automatically install [Netgen Remote Media bundle](https://github.com/netgen/NetgenRemoteMediaBundle/tree/4.0) so you have to follow it's [install instructions](https://github.com/netgen/NetgenRemoteMediaBundle/blob/4.0/docs/INSTALL.md) in order to properly configure it, add required routing etc.

## Database

The table of this bundle, `ngrm_remote_media_content_link`, is created by the Doctrine migrations of `netgen/remote-media-bundle`, together with the tables of Netgen Remote Media itself. Later changes to it are made by the Doctrine migrations of this bundle. Both require MySQL or MariaDB.

Run the migrations of `netgen/remote-media-bundle` first, then the ones of this bundle:

```
php bin/console doctrine:migrations:migrate --configuration=vendor/netgen/remote-media-bundle/migrations/doctrine.yaml
php bin/console doctrine:migrations:migrate --configuration=vendor/netgen/remote-media-ibexa/migrations/doctrine.yaml
```

* The migrations of this bundle have their own version table, `ngrm_ibexa_migration_versions`.
* They need the tables and columns created by the migrations of `netgen/remote-media-bundle`. If those are missing, they stop without changing anything and tell you which migrations to run first.

Run both commands, in this order, after every update of the bundles, for example as part of your deployment, so new migrations are applied. You can also run them from the Composer `post-update-cmd` (and/or `post-install-cmd`) scripts in your `composer.json`:

```json
{
    "scripts": {
        "post-update-cmd": [
            "@php bin/console doctrine:migrations:migrate --no-interaction --configuration=vendor/netgen/remote-media-bundle/migrations/doctrine.yaml",
            "@php bin/console doctrine:migrations:migrate --no-interaction --configuration=vendor/netgen/remote-media-ibexa/migrations/doctrine.yaml"
        ]
    }
}
```

If your project generates its own migrations with `doctrine:migrations:diff`, exclude `ngrm_ibexa_migration_versions` too. Add it to the `--filter-expression` from the [Netgen Remote Media upgrade instructions](https://github.com/netgen/NetgenRemoteMediaBundle/blob/4.0/docs/UPGRADE.md#upgrade-from-301-to-302), otherwise the diff drops the table.

## Build admin assets

The RichText editor plugin is compiled into the Ibexa RichText editor build (the `richtext` Encore configuration), so rebuild it.

On Ibexa 4.6:

```
php bin/console ibexa:encore:compile --config-name richtext
```

On Ibexa 5.0:

```
php bin/console ibexa:encore:compile --frontend-configs-name richtext
```

See [RICHTEXT.md](RICHTEXT.md) for the RichText configuration.
