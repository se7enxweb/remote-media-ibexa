# Migration from Netgen Remote Media 2

Netgen Remote Media 2 (`netgen/remote-media-bundle` 2.x, eZ Platform) stored everything about a resource in the
content: the field value was the Cloudinary resource as JSON in `data_text`, and RichText referenced resources
by their Cloudinary ID. Netgen Remote Media 3 stores resources and their usages (locations) in its own tables, and
content only references a location.

The migration runs on the database of a project already upgraded from eZ Platform 2.5 to Ibexa 4, and converts:

* the `ngremotemedia` field values to remote resources, remote resource locations and content links
  (`ngrm_remote_resource`, `ngrm_remote_resource_location`, `ngrm_remote_media_content_link`)
* the `ngremotemedia` field definitions: Netgen Remote Media 2 had no field settings, the default ones are stored
* the `ngremotemedia` custom tags in RichText fields: a remote resource location is created for each tag, and the
  tag is converted to the format described in [RICHTEXT.md](RICHTEXT.md)

All versions are migrated, archived ones included. Projects with many archived versions can delete the ones they
don't need before the migration (see below), so it has less to migrate.

## Before the migration

* The core upgrade is done: XmlText is converted to RichText, and `ibexa:migrate:richtext-namespaces` has been run.
* Netgen Remote Media 3 is installed and configured, see [INSTALL.md](INSTALL.md). Cloudinary accounts created before
  June 2024 use the `fixed` folder mode, which must be configured (`netgen_remote_media.cloudinary.folder_mode`).
  The Cloudinary account and keys must be the ones Netgen Remote Media 2 used: when none of a batch of at least 10
  requested resources exists on Cloudinary, and no resource has been found there yet (in this run, or among the
  resources stored by a previous run), the migration stops (fields migrated until then are kept and skipped by the
  next run).
* The variations used by the content exist in the Netgen Remote Media 3 configuration. Variation names are kept:
  fields use the variation group named after the content type identifier, RichText uses the group configured in
  `netgen_remote_media_ibexa.system.<scope>.richtext.variation_group`.
* Optionally, archived versions which aren't needed are deleted, e.g. with Ibexa's version cleanup command (it
  keeps the published version, and by default the configured number of the most recent archived versions):

  ```
  php bin/console ibexa:content:cleanup-versions --status=archived
  ```

  Which versions to keep is decided per project.

## Steps

1. Back up the database.

2. Create the tables of Netgen Remote Media with the Doctrine migrations of `netgen/remote-media-bundle`, which
   also create the `ngrm_remote_media_content_link` table of this bundle, then run the migrations of this bundle
   (see [INSTALL.md](INSTALL.md#database)):

   ```
   php bin/console doctrine:migrations:migrate --configuration=vendor/netgen/remote-media-bundle/migrations/doctrine.yaml
   php bin/console doctrine:migrations:migrate --configuration=vendor/netgen/remote-media-ibexa/migrations/doctrine.yaml
   ```

   Don't use `doctrine:schema:update`: the Ibexa tables aren't mapped with Doctrine ORM, so it would drop them.

3. Run the migration:

   ```
   php bin/console netgen:remote_media:ibexa:migrate_v2_to_v3
   ```

   Fields and custom tags which are already migrated are skipped, so the command can run again, e.g. after an
   interruption. It clears the Ibexa cache pool at the end.

   Check the RichText tags the command lists as left in the Netgen Remote Media 2 format, per content (see below),
   and fix them before editors change the content: the editor doesn't know these tags and removes them, with
   their resource ID, when the content is saved, so a later run can't migrate them anymore.

4. Reindex the content:

   ```
   php bin/console ibexa:reindex
   ```

5. Optionally, refresh the stored resources from Cloudinary (see below):

   ```
   php bin/console netgen:remote_media:refresh
   ```

   It replaces the alt text and caption of every resource with the ones on Cloudinary. Alt text and caption
   overrides of locations are not changed.

6. When everything is checked, drop the table of Netgen Remote Media 2:

   ```sql
   DROP TABLE ngremotemedia_field_link;
   ```

## Details

* Resources which aren't stored yet are loaded from Cloudinary, in batches of 100, for both fields and RichText.
  Resources stored by a previous run, by an earlier batch or by the field step are not requested again.
* Netgen Remote Media 2 kept the alt text and caption in each field value (per version and translation) and the
  caption in each RichText tag. Netgen Remote Media 3 keeps them on the resource (synchronized with Cloudinary)
  and, per usage, as alt text and caption overrides of a location. A resource loaded from Cloudinary gets the alt
  text and caption on Cloudinary. A field value or tag whose alt text or caption is not empty and differs from the
  one of the resource (the Cloudinary one) gets it as the override of its location, so nothing is lost and
  `netgen:remote_media:refresh` doesn't change it. Netgen Remote Media 2 never stored RichText captions on
  Cloudinary, so RichText captions mostly become overrides.
* An empty alt text or caption of a field value is not an override, so the field shows the alt text or caption of
  the resource on Cloudinary, which Netgen Remote Media 2 didn't show for it. A location can't keep an empty alt
  text on purpose: set the alt text on Cloudinary, or an override in the field, where that matters.
* The RichText template renders only the caption override of a tag's location as its caption, as Netgen Remote
  Media 2 rendered only the tag's own caption, not the caption of the resource.
* A field value which isn't valid JSON is listed in the output and not migrated.
* A resource used in a field which doesn't exist on Cloudinary (anymore) is listed in the output and created from
  the first field value using it (ordered by field ID and version), with the alt text and caption of that field
  value, so the field is migrated anyway. The alt texts and captions of other field values using it are compared
  with that field value. Its MD5 hash is the Cloudinary etag where the field value has it, otherwise empty.
* Each field version gets its own location, with the crops of the field value. The location source is
  `ibexa_content_<content type identifier>_<field identifier>`, as with fields edited in Netgen Remote Media 3.
* In RichText, all versions of a field share one location per resource and crop, with the source configured in
  `richtext.location_source`. The editor works on copies of the locations it loads (see
  [RICHTEXT.md](RICHTEXT.md#remote-resource-locations)), so editing a draft never changes the shared location.
  An inline tag replaces its paragraph: the paragraph's content before and after it stays in a paragraph before and
  after the tag. A tag in a list is moved right after the list, in the order of the tags, because Ibexa renders only
  the paragraphs of a list item and the editor removes everything else from it; the paragraph of the list item
  stays when the list item has other content, list items and lists left without content are removed. Tags in a list
  which can't be migrated are moved after the list too (an inline tag in its own paragraph), so the next run
  converts them in place, in their order. `variation` becomes `variationName`, `cssclass` becomes `cssClass`,
  `align` (or the `ezxhtml:align` attribute AlloyEditor stored) becomes `alignment` (`middle` becomes `center`),
  and the caption becomes the caption override of the location (see above). Tags with the same resource and crops
  but different captions get different locations.
* A converted RichText field is stored only if it doesn't add RichText validation errors.
* Tags which can't be migrated are left in the Netgen Remote Media 2 format and listed per content, with the field,
  version and reason: the resource doesn't exist on Cloudinary or can't be stored, the tag has no resource ID (also
  when the tag has no `resourceId` value at all), the tag isn't in a paragraph (e.g. in a title, or in a table cell
  without a paragraph), or the converted field would be invalid. Fix them before the content is edited (e.g. upload
  the missing resource and run the migration again, or replace the tag in the editor). Resources whose name is
  longer than the 255 characters Netgen Remote Media 3 can store are listed per field using them, and those fields
  are not migrated, as the resource exists on Cloudinary.
* The JSON of Netgen Remote Media 2 stays in `data_text` of migrated fields. Netgen Remote Media 3 doesn't read it,
  and new versions don't copy it.
* Remote media in Netgen Layouts blocks and collections is migrated by `netgen/layouts-remote-media` 2, with its
  `netgen-layouts:remote-media:migrate-v1-to-v2` command.
