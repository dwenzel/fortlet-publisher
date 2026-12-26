## 1. Online media references

- [ ] 1.1 `OnlineMediaConverter` (`onlineMedia`) on the base of the image converters: references whose file has an online media helper, option `platforms`; validation of options; unit tests
- [ ] 1.2 `ImageSizes`: process online media files as JPEG; a result that uses the original gives no size; functional test with YouTube and Vimeo files and previews present in `typo3temp` of the test instance
- [ ] 1.3 Option `previewField`: sizes from the first published image of that field; functional test

## 2. Player, id and platform

- [ ] 2.1 `EmbedUrlConverter` (`embedUrl`): hosts, `noCookie`, `parameters` with `{id}`, Vimeo hash, autoplay; unit tests per platform
- [ ] 2.2 `MediaIdConverter` (`mediaId`) and `MediaPlatformConverter` (`mediaPlatform`); the mapping check reports all three outside `onlineMedia`; tests

## 3. Documentation and checks

- [ ] 3.1 Documentation: Mapping/Images (online media, preview, example for a text and media element), Mapping/Converters, the hosts for a content security policy; `CHANGELOG.md`
- [ ] 3.2 Unit and functional tests, PHPStan, `openspec validate --all --strict`
