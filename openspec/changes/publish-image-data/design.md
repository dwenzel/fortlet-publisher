# Design

## Context

- Mapping runs per page, independent of any target. `PageMapper::map()` gives one document, and every target receives it. Checksums are kept per target and compare that document.
- Converters get a `ConversionContext` with the table, the record and the site. Nested data (`object`, `records`, installation converters) is mapped through `ConversionContext::mapData()` / `DataMapper::map()` against a record.
- `LinkResolver` already turns file links into absolute URLs. A path from the storage is completed with the scheme and host of the site's base URL.
- In a backend request, TYPO3's `DeferredBackendImageProcessor` defers `Image.CropScaleMask` tasks. The processed file's address then points to a URL that produces the file on first request. Publishing runs in backend requests (page action, queue, buttons) and from the console. The processor is skipped when the context has a `fileProcessing` aspect with `deferProcessing` off.
- Templates differ in the shape they read. One set reads `picture: { sourceTextMedia: { sourceS, sourceM, sourceL }, img: { src, alt, width, height } }`, another a flat `image: { src, alt, width, height }`.

## Goals / Non-Goals

**Goals:**
- Any shape of image data can be configured in the mapping file, with the existing converters for shaping.
- Every published address is absolute and points to a file that exists when the page is sent.
- File links and images use one rule for addresses.

**Non-Goals:**
- Files managed by the Fortlet server (uploads, variants produced by the server). They come later with the server's `deliver-assets` change.
- Several file hosts per target (see "Later: several file hosts per target").
- Detecting changes to file metadata as edits of the pages that use the file.
- Images in rich text (`<img>` in the bodytext). They stay as the rich text converter leaves them.

## Decisions

### Base address per target, mapping per target
`fileBaseUrl` is an optional key of each entry in `fortletTargets`, read by `TargetConfigurationParser` and kept on `Target`.

Because file addresses now depend on the target, mapping gets the target:
- `PageMapper::map(int $pageUid, ?Target $target = null)`;
- `DataMapper::map(..., ?Target $target = null)`;
- `SharedSource::document(Site, SiteLanguage, array $options, ?Target $target = null)`;
- `ConversionContext` carries it, and `mapData()` passes it on.

The callers that send data pass the target they send to: page actions, scheduled run, queue sender, shared publisher. The mapping check passes none. Without a target, addresses are completed with the site's base URL.

- **Alternative: one base address per site.** Rejected by the user: preview and production may be served from different hosts, for example the CMS and a content delivery host.
- **Alternative: map once with placeholders and fill in the host per target before sending.** Rejected: file links inside rich text are plain strings in markup, so placeholders would have to be found and replaced inside text.
- **Alternative: an ambient context aspect for the target, so the interfaces stay unchanged.** Rejected: the target would be hidden state that installations' converters would have to know about. The explicit parameter breaks own implementations once, and the change says so.

Cost: a page sent to two targets is mapped twice. The processed images are shared, because the sizes do not depend on the target. The publish action maps per target already, since it sends to one target at a time.

### Later: several file hosts per target
The address service is the one place that decides the host. A later change can let a target list several hosts, each chosen by storage or by path prefix, for example `/fileadmin/` on the CMS and a storage on a content delivery host. `fileBaseUrl` then stays the default host. Nothing in this change prevents that.

### One service for file addresses
A new `FileAddresses` service turns a file or processed file into its absolute address:
- the public URL as is, if it is absolute;
- otherwise the path completed with the target's `fileBaseUrl`, or with the site's base URL.

`LinkResolver::file()` and the image converters use it. A file without a public URL (non-public storage) has no address: its reference is not published, and a link to it is removed.

### `image` and `images` map `data` against the reference
The converters read the visible references of the field with `FileRepository`/`RelationResolver`, in their sorting order, and leave out:
- hidden and deleted references, and references outside their time window;
- missing or deleted files.

With the option `fileTypes`, only files of the listed types (TYPO3's file types: `image`, `video`, `audio`, `text`, `application`) are published. A media field such as `assets` of text and media elements holds images, online videos and documents together; templates that render a picture leave the others to their own mapping.

For each reference, they map `data` with `ConversionContext::mapData()`:
- The record is the merged properties of the `FileReference` (the reference's values over the file's metadata). So `alternative`, `title` and `description` fall back to the metadata, as in TYPO3's own rendering.
- The table is `sys_file_reference`.
- The context carries the current reference and the sizes of the image.

- **Alternative: a fixed output object `{ src, width, height, alt, sizes: {...} }`.** Rejected: every set would need an installation converter to reshape it, while `object` and plain fields already shape data.

### `imageUrl`, `imageWidth` and `imageHeight` read the current reference
They read no field and take the option `size`. Each size is processed once per reference and mapping run, and cached in the context, so `src` and `sourceS` share one processed file.

Processing follows TYPO3's `ImageService`:
- `File::process(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, [...dimensions, 'crop' => area])`.
- The area comes from `CropVariantCollection::create($reference->getProperty('crop'))->getCropArea($variant)`, made absolute for the file. An empty area means no crop.
- During processing, the context's `fileProcessing` aspect is set to `new FileProcessingAspect(false)` and restored afterwards. So the file exists before the page is sent, also in backend requests.

Special files:
- An SVG gets its original file for every size: TYPO3 does not scale it, and the processed file uses the original. Width and height come from the file's metadata.
- A file that is not an image (its file type is not image) gets its own address for every size, and no width or height. The file type is used, not `$GLOBALS['TYPO3_CONF_VARS']['GFX']['imagefile_ext']`: that list includes `pdf` and `ai`, which TYPO3 would render as a preview image.

In backend requests, TYPO3 applies the file permissions of the backend user to storages. The published data must not depend on who publishes. So the check that a file exists and the processing run with the storage's permission checks turned off, as in the frontend, and the setting is restored afterwards.

### Checking: sizes as a scope of validation
The `image` converter checks its options:
- `data` is present;
- `cropVariant` is a string;
- every size has only the keys `width`, `height`, `maxWidth`, `maxHeight`, with positive whole numbers.

Then it validates its `data` with the size names as scope. `imageUrl`, `imageWidth` and `imageHeight` report:
- an unknown size, if the scope has no such name;
- "used outside the data of an image", if there is no scope.

For this, `ConverterRegistry` (or a small validation context passed with it) gains an optional image scope, which nested `object` validation passes on.

## Risks / Trade-offs

- **[Processing during publishing takes time]**
  - The first publication of a page with large images scales them in the request.
  - Mitigation: processed files are reused on later publications. Jobs with subpages run in the scheduled command, not in the request.
- **[Processed files can be removed]**
  - "Remove temporary assets" or a cleared `_processed_` folder breaks published addresses until the pages are published again.
  - Mitigation: the README says so. The addresses contain a hash of the configuration, so republishing produces them again.
- **[Metadata edits are not detected]**
  - Changing a file's alternative text in the file list does not mark the pages that use it as edited.
  - Mitigation: documented, as for other records the content only refers to.
- **[Existing file links change]**
  - Targets that set `fileBaseUrl` get new addresses for file links. The data differs from the last publication, so such pages are sent again on their next publication. The page tree does not show them as edited, because that status comes from edit times.
  - Mitigation: expected. Publish the affected sections again, for example as a job with subpages.
- **[Own page mappers and shared sources break]**
  - Installations that implement `PageMapper` or `SharedSource` must add the target parameter.
  - Mitigation: marked as breaking in the proposal and the README. The extension is not released yet.

## Migration Plan

- Without `fileBaseUrl`, file links stay as they are, and no page changes until a mapping file uses the image converters.
- An installation:
  - adds the target parameter to its own page mapper or shared sources, if it has any;
  - sets `fileBaseUrl` on targets whose files are served from another host;
  - adds image properties to its mapping file and checks it with `fortlet:mapping:check`;
  - declares the properties in its template set's types, if they are checked there.
- Rollback: remove the image properties from the mapping file and republish.

## Open Questions

- Whether a set needs the size dimensions for every source (for `srcset` with width descriptors) or only for `img`. The converters allow both, so the mapping file decides.
