## MODIFIED Requirements

### Requirement: Absolute addresses of images
Every address of an image SHALL follow the way the target the data is sent to receives files. For a target with external files, it SHALL be absolute: an address the file storage gives as absolute SHALL be published unchanged, other addresses SHALL be completed with the base address for files of the target. For a target that sets `files: upload`, it SHALL be the managed address of the content sent.

#### Scenario: Address on the file host
- **GIVEN** the target sets `fileBaseUrl: https://cms.example.org`
- **WHEN** an image in the local file storage is published to that target
- **THEN** its addresses start with `https://cms.example.org/`

#### Scenario: Uploaded image
- **GIVEN** the target sets `files: upload`
- **WHEN** an image is published to that target
- **THEN** each of its addresses has the form `/files/<digest>/<name>`
