# Design

## Context

A converter receives the value of one field. To read more fields of the same record, a converter can map further properties through the conversion context (`mapNested`), as `object` and `selection` already do. The converter `date` takes the time zone from PHP's default time zone, which TYPO3 sets from its configuration (`SYS.phpTimeZone`). TYPO3 stores date fields as timestamps of midnight in that time zone, or as native dates. It stores time fields (`format: time`) as seconds since midnight.

## Goals / Non-Goals

**Goals:**
- Combine several checkboxes into one list.
- Combine a date field and a time field into one date-time.

**Non-Goals:**
- A general way to compute a value from any number of fields, such as an expression language.
- A time of day without a date ("10:00"). The target formats times from a date-time.
- Time zones per site. All sites of an installation share its time zone.

## Decisions

### `flags` as its own converter

`flags` reads no field and maps each named field with `present` through `mapNested`. It then collects the entries of the fields that are set.
- Alternative: an option `fields` for `map`. This was not chosen: `map` looks up one value in a table, while `flags` asks a yes/no question of each field. Mixing both would make the options of `map` depend on each other.
- The entry may be a plain value or a list. That matches `map`, so a list for a template looks the same whether one or several fields decide it.

### `time` and `fallback` as options of `date`

The date-time is a date with more detail, so the options belong to `date`.
- Alternative: a separate converter, such as `datetime`. It would need the same parsing of timestamps and native dates.
- The date is read first: the property's field, then `fallback` if that gives no date. The time is then set on the date in the installation's time zone (`setTime(hours, minutes, seconds)`), so summer time gives the right offset.
- Adding seconds to the midnight timestamp would be wrong on the days the clock changes.

### Time 0 counts as not set

TYPO3 shows a time field with 0 as empty, so 0 cannot be told apart from midnight. The property is left out in both cases.
- Events at exactly midnight would lose their time. A target that needs them has to map the date alone as well.

### Checks in the parser

The options are validated like other converter options:
- `time` and `fallback` must be non-empty strings;
- `values` of `flags` must be a non-empty map from field names to plain values or lists of them;
- `time` with `format: date` is a problem.

Whether a field exists in the table is not checked, as for `field` today.

## Risks / Trade-offs

- [A time field holding a full timestamp, as custom defaults may write] → A value of 86400 or more is no time of day. It counts as not set rather than giving a wrong time.
- [The installation's time zone differs from the zone editors think in] → Documented in the README: the time zone is TYPO3's `SYS.phpTimeZone`.
