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

This bundle ships no migrations. Its table `ngrm_remote_media_content_link` is created by the Doctrine migrations of `netgen/remote-media-bundle`, which also create the tables of Netgen Remote Media itself. They require MySQL or MariaDB.

All Netgen Remote Media packages share the migrations of `netgen/remote-media-bundle` and one version table, `ngrm_migration_versions`, because:

* one command updates the database of every installed package, instead of a separate command and version table for each package
* the table is always created after `ngrm_remote_resource_location` of Netgen Remote Media, which it references

Run the migrations of `netgen/remote-media-bundle`:

```
php bin/console doctrine:migrations:migrate --configuration=vendor/netgen/remote-media-bundle/migrations/doctrine.yaml
```

Run this command after every update of the bundles, for example as part of your deployment, so new migrations are applied. See the [Netgen Remote Media install instructions](https://github.com/netgen/NetgenRemoteMediaBundle/blob/4.0/docs/INSTALL.md#database) for running it automatically from the Composer scripts.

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
