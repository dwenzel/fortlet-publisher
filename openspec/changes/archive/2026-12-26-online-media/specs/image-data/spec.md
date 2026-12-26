## ADDED Requirements

### Requirement: Online media
The converter `onlineMedia` SHALL compute an object for the first published reference of a file reference field whose file is a video on a platform TYPO3 has a helper for, such as YouTube or Vimeo. The option `platforms` SHALL limit them to the listed platforms. The properties SHALL be given by the option `data`, mapped against the reference as for `image`. Without such a reference, the property SHALL be left out.

#### Scenario: Video next to an image
- **GIVEN** a text and media element references an image and then a YouTube video in its field `assets`
- **WHEN** the element is mapped with `{ field: assets, as: onlineMedia, data: { title: title } }`
- **THEN** the property is an object with the video's title

#### Scenario: No video
- **WHEN** an element that references only images is mapped with `as: onlineMedia`
- **THEN** the property is left out

#### Scenario: Limited to a platform
- **GIVEN** an element references a Vimeo video
- **WHEN** it is mapped with `{ field: assets, as: onlineMedia, platforms: [youtube] }`
- **THEN** the property is left out

### Requirement: Preview images of online media
In the data of `onlineMedia`, `imageUrl`, `imageWidth` and `imageHeight` SHALL give the sizes of the video's preview image, produced by the CMS from the platform's preview as JPEG files of the storage, and published as other image sizes: uploaded to targets with `files: upload`, otherwise addressed on the file host. When there is no preview, the sizes SHALL have no value.

#### Scenario: Preview in a size
- **GIVEN** a YouTube video whose preview is 1280×720 pixels
- **WHEN** it is mapped with the size `s: { maxWidth: 320 }` and `{ as: imageUrl, size: s }`
- **THEN** the value is the address of a JPEG file of 320×180 pixels, and the target `preview` with `files: upload` receives it as a managed file

#### Scenario: No preview available
- **GIVEN** the platform gave no preview for a Vimeo video
- **WHEN** it is mapped with `{ as: imageUrl, size: s }`
- **THEN** the property is left out, and it is not the address of the video

### Requirement: Own preview image of online media
With the option `previewField` of `onlineMedia`, the sizes SHALL be made from the first published image of that field of the same record, when there is one; the other properties SHALL still come from the video's reference.

#### Scenario: Own preview image
- **GIVEN** a hero teaser references a YouTube video in `assets` and an image "hall.jpg" in `video_image`
- **WHEN** it is mapped with `{ field: assets, as: onlineMedia, previewField: video_image }`
- **THEN** the sizes are made from "hall.jpg" and the other properties from the video's reference

### Requirement: Address of the player
In the data of `onlineMedia`, the converter `embedUrl` SHALL give the address of the platform's player for the video: `https://www.youtube-nocookie.com/embed/<id>` for YouTube and `https://player.vimeo.com/video/<id>` with `dnt=1` for Vimeo, and with `h=<hash>` for unlisted Vimeo videos. With `noCookie: false`, YouTube SHALL use `https://www.youtube.com/embed/<id>` and Vimeo SHALL leave out `dnt`. For other platforms, `embedUrl` SHALL give no value.

#### Scenario: Unlisted Vimeo video
- **GIVEN** a reference to the Vimeo video `226620746/a1b2c3`
- **WHEN** it is mapped with `{ as: embedUrl }`
- **THEN** the value is `https://player.vimeo.com/video/226620746?h=a1b2c3&dnt=1`

#### Scenario: YouTube without the privacy-enhanced host
- **GIVEN** a reference to the YouTube video `bNCzbzypWXY`
- **WHEN** it is mapped with `{ as: embedUrl, noCookie: false }`
- **THEN** the value is `https://www.youtube.com/embed/bNCzbzypWXY`

### Requirement: Parameters of the player
The option `parameters` of `embedUrl` SHALL add query parameters per platform, in their order, with `{id}` replaced by the video's id. When the reference sets autoplay, `autoplay=1` and the platform's parameter for muting (`mute=1` for YouTube, `muted=1` for Vimeo) SHALL be added.

#### Scenario: YouTube with parameters
- **GIVEN** a reference to the YouTube video `bNCzbzypWXY`
- **WHEN** it is mapped with `{ as: embedUrl, parameters: { youtube: { rel: 0, loop: 1, playlist: '{id}' } } }`
- **THEN** the value is `https://www.youtube-nocookie.com/embed/bNCzbzypWXY?rel=0&loop=1&playlist=bNCzbzypWXY`

#### Scenario: Autoplay
- **GIVEN** a reference to a YouTube video that sets autoplay
- **WHEN** it is mapped with `{ as: embedUrl }`
- **THEN** the value contains `autoplay=1` and `mute=1`

### Requirement: Id and platform of online media
In the data of `onlineMedia`, `mediaId` SHALL give the video's id on its platform and `mediaPlatform` the name of the platform (`youtube`, `vimeo`, ...). The mapping check SHALL report `embedUrl`, `mediaId` and `mediaPlatform` used outside the data of `onlineMedia`.

#### Scenario: Id and platform
- **WHEN** a reference to the YouTube video `bNCzbzypWXY` is mapped with `{ id: { as: mediaId }, platform: { as: mediaPlatform } }`
- **THEN** the values are `bNCzbzypWXY` and `youtube`

#### Scenario: Used outside online media
- **WHEN** a mapping uses `{ as: embedUrl }` for a field of a content element
- **THEN** the mapping check reports that `embedUrl` is only used in the data of `onlineMedia`
