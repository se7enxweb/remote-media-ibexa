# Remote media in the RichText field

The bundle adds a Netgen Remote Media button to the RichText (CKEditor 5) toolbar in the admin UI. Selected
resources are stored in the RichText XML as the `ngremotemedia` custom tag and rendered server side.

## Setup

No imports are needed, everything is registered by the bundle:

* the CKEditor plugin is added to the RichText editor build through
  `Resources/encore/ibexa.richtext.config.manager.js`
* the plugin configuration is exposed as `ibexa.richText.ngremotemedia` by an admin UI Twig component
  (`admin-ui-script-head` group), so it is built only when the admin UI layout is rendered
* the `ngremotemedia` custom tag and the toolbar button (`admin_group`) are prepended to the configuration when
  `IbexaFieldTypeRichTextBundle` is enabled

Rebuild the admin assets after installing or updating the bundle, including the `richtext` build
(`--frontend-configs-name richtext` on Ibexa 5.0):

```
php bin/console ibexa:encore:compile --config-name richtext
```

The editor uses the Netgen Remote Media AJAX routes and the `ngrm/upload` policy, same as the field type.

## Remote resource locations

Each element stores the ID of a remote resource location, which holds the crop settings, the watermark text and the
alt text and caption overrides. Every version, translation and copy of the content starts with the same location IDs
as the version it was created from, so the editor never changes stored locations:

* the first change of an element in the editor creates a copy of its location with the change, and the element is
  switched to the copy (`copyLocationsOnChange`), so a draft never changes the published version or other drafts;
  opening the editor without changes creates nothing
* the form is submitted only after pending location requests have settled, and a failed request is reported with an
  error notification
* when the Ibexa autosave runs while a location is still being created, the draft is autosaved again once the
  pending location requests have settled, as the autosave leaves out elements without a location

Removing an element or replacing its resource keeps its location while editing, as the element can come back through
undo, paste or drag and drop. When the form is submitted (not with the autosave):

* the locations the editor created or copied which no RichText field on the page references anymore are deleted
* the stored locations the editor loaded which no RichText field on the page references anymore (replaced by copies,
  or of removed elements) are sent with the form (`ngremotemedia_unused_locations`), and deleted once the content is
  saved if no field references them anymore, as other versions may still reference them

When the edit is cancelled, the draft is deleted (or, for new content without a draft, nothing is stored), so all
locations the editor created or copied are deleted, also those still in the editor data.

Locations are also deleted together with the RichText fields which reference them. When a draft is discarded, or a
version, translation, content or field definition is deleted (including archived versions over the configured
limit), the locations referenced by the deleted RichText fields are deleted at the end of the request or console
command, but only those which no other field references anymore: a RichText field of any version, translation or
content (a copy of the content keeps the same location IDs), or a Netgen Remote Media field.

## Configuration

All settings are siteaccess aware and optional, these are the defaults:

```yaml
netgen_remote_media_ibexa:
    system:
        default:
            richtext:
                # Variation group used for cropping in the editor and for rendering on the site
                variation_group: default
                # Source stored on remote resource locations created from RichText
                location_source: ibexa_richtext
                allowed_types: []
                allowed_visibilities: []
                allowed_tags: []
                # Upload is also disabled for users without the ngrm/upload policy
                disable_upload: false
                # Folder paths for browsing and uploading, e.g. "media/articles"
                folder: ~
                parent_folder: ~
                upload_context: {}
```

A scope overrides only the settings it defines. The editor offers crop variations of the group configured for
the admin siteaccess, while the site renders with the group of its own siteaccess, so keep `variation_group` the
same for both (e.g. set it in the `default` scope).

The toolbar button is configured as usual for RichText (`ibexa_richtext` instead of `ezrichtext` on Ibexa 5.0):

```yaml
ibexa:
    system:
        admin_group:
            fieldtypes:
                ezrichtext:
                    toolbar:
                        ngremotemedia_group:
                            buttons:
                                ngremotemedia:
                                    visible: false
```

## Rendering

The custom tag is rendered with `@ibexadesign/ngremotemedia/richtext/custom_tag.html.twig`, which includes the
Netgen Remote Media template configured in `netgen_remote_media.templates.view_resource` (by default
`@NetgenRemoteMedia/app/view_resource.html.twig`) inside a `div.ngremotemedia-richtext` wrapper, which gets
`text-align` for the alignment set in the editor. Same as the field template, protected resources are rendered only
for users with the `ngrm/read_protected` policy, with an authenticated URL. The template receives the tag parameters
as `params`:

| Parameter       | Description                                                |
|-----------------|------------------------------------------------------------|
| `locationId`    | ID of the remote resource location                         |
| `variationName` | Selected variation, if any                                 |
| `cssClass`      | CSS class entered in the editor, if any                    |
| `alignment`     | Alignment set in the editor (`left`, `center`, `right` or `justify`), if any |

When the location has a caption override, set for this usage in the Netgen Remote Media dialog, the template wraps
the resource in a `<figure class="ngremotemedia-figure">` with the caption override in a `<figcaption>`. The
caption of the resource, shared by all usages and synchronized with Cloudinary, is not rendered as a figcaption.
The alt text of the rendered resource is the alt text override of the location, or else the one of the resource.

To override it, either add `templates/themes/<your theme>/ngremotemedia/richtext/custom_tag.html.twig`, or set
another template for the tag:

```yaml
ibexa_fieldtype_richtext:
    custom_tags:
        ngremotemedia:
            template: '@ibexadesign/richtext/remote_media.html.twig'
```

The custom tag is intentionally not enabled in `fieldtypes.ezrichtext.custom_tags` (`ibexa_richtext` on Ibexa 5.0), as that would add the generic
custom tag button and form to the editor.
