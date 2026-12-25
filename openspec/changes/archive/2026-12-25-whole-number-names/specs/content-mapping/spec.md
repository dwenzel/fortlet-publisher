## ADDED Requirements

### Requirement: Names that are whole numbers
The names of data properties, slots and menu lists in the mapping file SHALL NOT be whole numbers, at any level, as they become keys of JSON objects. A mapping file with such a name SHALL be invalid, with a problem at the location of the name. Names that contain another character SHALL stay valid.

#### Scenario: Slot named by a number
- **WHEN** the default page entry has a slot named `0`
- **THEN** the mapping file is invalid, the problem is at `pages.default.slots.0`, and nothing is sent

#### Scenario: Name with a leading zero
- **WHEN** a content type has a data property named `07`
- **THEN** the name is accepted
