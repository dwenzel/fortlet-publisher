## 1. Target configuration

- [ ] 1.1 `Target::$files` (`external`|`upload`), parsed from the key `files`; invalid values and external targets without an absolute file host make the target unusable (unit tests)
- [ ] 1.2 `FileAddresses` returns absolute addresses only for external targets (functional test for the site base without host)

## 2. Managed addresses

- [ ] 2.1 Digest cache `fortlet_publisher_digests` and a `FileDigests` service (storage, identifier, size, time as key; streamed SHA-256)
- [ ] 2.2 `FileAddresses` in upload mode: `/files/<digest>/<name>`, name from the original with the content's extension; report the file to the collector
- [ ] 2.3 `FileUsageCollector::upload()` and `FileUsage::$uploads` (in memory, not stored); functional tests for images, sizes, SVG, `fileUrl`, links to files in rich text and link fields

## 3. Client and uploader

- [ ] 3.1 `TargetClient::missingFiles()` and `uploadFile()` in `HttpTargetClient` (chunks of 500, streamed body, media type, upload timeout); outcomes for 200/201/400/413/415 and transport errors (unit tests with a mock handler)
- [ ] 3.2 `FileUploader`: ask, upload missing, result per digest

## 4. Publishing

- [ ] 4.1 `Publisher::publish()` uploads before sending; failure recorded with the files named, document not sent
- [ ] 4.2 `Publisher::batch()` uploads the union once, sends entries whose files are there, merges failures at their indexes
- [ ] 4.3 `SharedPublisher` collects and uploads the files of shared documents
- [ ] 4.4 Labels for the upload failure reasons; backend and console messages show them (functional tests with a fake target client for single, batch, queue, scheduled run and shared)

## 5. Documentation and checks

- [ ] 5.1 README: `files`, managed addresses, failures, digest cache, migration from a file host
- [ ] 5.2 All tests, PHPStan, `openspec validate --all --strict`
