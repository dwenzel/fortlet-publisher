## Why

Text and media elements often reference a video on YouTube or Vimeo instead of an image. TYPO3 stores such a video as a file of its own (`.youtube`, `.vimeo`) with an online media helper. The publisher can map these references today, but only with the fields of the reference: it cannot give the address of the player, nor a preview image. A frontend needs both, because it shows the preview with a play button and loads the player only when the visitor asks for it, often only after consent.

The preview image is the hard part. TYPO3 fetches it from the platform into `typo3temp/assets/online_media/`, which is not part of a file storage and is not uploaded. TYPO3's own processing, however, can scale an online media file: it scales the fetched preview and stores the result as a processed file of the storage, like any scaled image. The publisher can use that, so the preview is published like other image sizes: uploaded to targets with `files: upload`, and with an address on the file host for others.

## What Changes

- New converter `onlineMedia`: like `image`, for the first published reference of a field whose file is an online media file (by default of any platform; the option `platforms` limits them). Its `data` is mapped against the reference; `imageUrl`, `imageWidth` and `imageHeight` give the sizes of the preview image.
- Option `previewField` of `onlineMedia`: a file field of the same record whose first published image is used as the preview instead of the platform's.
- New converters for the data of an online media reference: `embedUrl` (the player's address, with privacy-enhanced hosts by default, options `noCookie` and `parameters`, and the reference's autoplay setting), `mediaId` (the id on the platform) and `mediaPlatform` (`youtube`, `vimeo`, ...).
- Sizes of online media files: produced from the platform's preview by TYPO3's processing, as JPEG. When there is no preview (the platform does not answer, the video is private), the sizes have no value instead of the address of the video.
- Documentation for integrators, including the hosts a content security policy has to allow for the players: `www.youtube-nocookie.com` (or `www.youtube.com` without `noCookie`) and `player.vimeo.com` in `frame-src`.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `image-data`: online media references with their preview sizes, the player's address, id and platform.

## Impact

- New `OnlineMediaConverter` (based on the image converters), `EmbedUrlConverter`, `MediaIdConverter`, `MediaPlatformConverter`; registered as built-in converters.
- `ImageSizes`: online media files are processed instead of being returned unscaled; sizes that fall back to the original file are left out.
- `FileAddresses`: unchanged; a processed preview is an image file and is uploaded or addressed as such. The video itself keeps the platform's address as before.
- Unit and functional tests with YouTube and Vimeo files whose previews are present in the test instance (no network access in tests).
- Documentation (Mapping/Images, Mapping/Converters), `CHANGELOG.md`.
- No change to the contract with targets.
