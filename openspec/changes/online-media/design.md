## Context

- `AbstractImageConverter` selects the published references of a field (`fileTypes` filter), creates a `CurrentImage` per reference and maps `data` against it. `ImageSizes::produce()` returns the file itself, without dimensions, for files that are not of type image; online media files have the type video.
- TYPO3 13 and 14 register `PreviewProcessing` (core) as a file processor: for an online media file and the task `Image.CropScaleMask`, it calls the helper's `getPreviewImage()` (which fetches the thumbnail into `typo3temp/assets/online_media/` once) and scales that file. The result is a processed file in the storage's processing folder, for example `fileadmin/_processed_/d/0/csm_<name>_<hash>.png`. If there is no preview, the processor does not apply and the processed file uses the original (the `.youtube` file), whose public URL is the video page.
- Tried in a TYPO3 13 instance: a YouTube file processed with `maxWidth` 320 and 1280 gave PNG files of 320×180 and 1280×720; a Vimeo file without a fetched preview gave the original.
- `OnlineMediaHelperInterface::getOnlineMediaId()` gives the id; for Vimeo it may be `<id>/<hash>` for unlisted videos.

## Goals / Non-Goals

**Goals:**
- Map a reference to a YouTube or Vimeo video with everything a frontend needs to show a preview and load the player on request.
- Publish preview images through the existing file handling, so they are uploaded or addressed like other images.

**Non-Goals:**
- Consent handling. The frontend decides when to load the player; the publisher only provides its address.
- Local video and audio files (MP4, MP3): they are files with a public address and already work with `file`/`image` and `fileUrl`.
- Platforms other than YouTube and Vimeo for `embedUrl`. Other registered platforms get `mediaId` and `mediaPlatform`; `embedUrl` gives no value for them.

## Decisions

- **A converter of its own instead of `image` with `fileTypes: [video]`.** `video` also matches MP4 files, which have no platform and no player. `onlineMedia` selects references whose file has an online media helper, and `platforms` limits them to the listed helper names (`youtube`, `vimeo`). Like `image`, it gives the first such reference; a list (`onlineMediaList`) is not needed by any known template and can follow.
- **Preview sizes through `ImageSizes`.** For an online media file, `produce()` processes it like an image, with `fileExtension: jpg` so the previews are JPEG like the platforms' thumbnails. If the processed file uses the original file, there is no preview and the size is null. Crop variants do not apply (an online media reference has no crop).
- **`previewField`.** When set and the record has a published image reference in that field, the sizes come from that image (with its crop) instead of the platform's preview. This covers a separate preview image per element, as hero teasers with video often have. The reference fields (`title`, `description`, ...) still come from the video's reference.
- **`embedUrl`.**
  - YouTube: `https://www.youtube-nocookie.com/embed/<id>`, or `https://www.youtube.com/embed/<id>` with `noCookie: false`.
  - Vimeo: `https://player.vimeo.com/video/<id>`, with `h=<hash>` for unlisted videos and `dnt=1` unless `noCookie: false`.
  - `parameters`: a map of query parameters per platform, for example `{ youtube: { rel: 0, loop: 1, playlist: '{id}' }, vimeo: { title: 0 } }`; `{id}` is replaced by the video id. Values are encoded; order is kept.
  - Autoplay: when the reference sets `autoplay`, `autoplay=1` and `mute=1` (YouTube) or `muted=1` (Vimeo) are added, as TYPO3's renderers do, since browsers allow only muted autoplay.
- **Where these converters may be used.** `embedUrl`, `mediaId` and `mediaPlatform` are only valid in the `data` of `onlineMedia`; the mapping check reports them elsewhere, as it does for `imageUrl`.
- **Change detection.** The video's file uid is reported as used, as for images. A changed preview on the platform is not detected; TYPO3 keeps the fetched preview until `typo3temp` is cleared.

## Risks / Trade-offs

- [The CMS cannot reach the platform when a preview is first needed] → the sizes have no value, the frontend shows no preview image; the next publication after the preview is fetched includes it.
- [Fallback storage deprecation] → not used: the preview is reached through the online media file's own storage and core's processor, not through a `typo3temp` path.
- [Mapping check without network] → the check validates options only and does not fetch previews.

## Migration Plan

None. Existing mappings are unchanged; `image` with `fileTypes` behaves as before.

## Open Questions

None.
