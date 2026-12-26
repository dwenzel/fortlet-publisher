..  _converters:

==========
Converters
==========

A property is computed by a converter, named by `as`. The default is `text`.
`{ value: … }` sets a fixed value.

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    data:
      headline: header
      body: { field: bodytext, as: richtext }
      theme: { value: light }

Installations can :ref:`add converters <own-converter>`.

..  confval-menu::
    :name: converters-menu
    :display: list

..  _converters-text:

Text and numbers
================

..  confval:: text
    :name: converter-text

    The value as a string.

    `stripTags: true` gives plain text: markup is removed, entities are decoded
    and white space is collapsed, for example for teasers that templates
    shorten.

..  confval:: firstText
    :name: converter-firstText

    The text of the first field in `fields` that is not empty, as TypoScript's
    `field = nav_title // title` reads it. It reads no field of its own:
    `{ as: firstText, fields: [nav_title, title] }`.

..  confval:: htmlText
    :name: converter-htmlText

    Text as HTML, for templates that print a value unescaped: special
    characters are escaped, entities are kept.

    `softHyphen`
        Text that becomes a soft hyphen (`&shy;`), for example `'--'`.

..  confval:: label
    :name: converter-label

    A label of a language file in the language of the record.

    `key`
        An `LLL:` reference with `%s`, which is replaced by the value of the
        field: `{ field: kind, as: label, key: 'LLL:EXT:my_site/Resources/Private/Language/locallang.xlf:kind.%s' }`.
        A value without a label is left out.

    `default`
        An `LLL:` reference for an empty field. Without `key`, a filled field
        gives its own text.

..  confval:: lines
    :name: converter-lines

    A list of the non-empty lines.

..  confval:: richtext
    :name: converter-richtext

    Markup with resolved :ref:`links <links>`.

..  confval:: link
    :name: converter-link

    The resolved address of a link field.

    `part`
        `url`, the default, gives the address. `target` gives the target of the
        link, such as `_blank`. `email` gives the address of an email link
        without `mailto:` and parameters, `mailto` the same address as a
        `mailto:` link. A part the field does not have is left out.

..  confval:: pagePath
    :name: converter-pagePath

    The address of a page on the Fortlet site, in the language of the record.
    It reads no field. Without options, the mapped page, or the page the record
    is on.

    `page: siteRoot`
        The site's root page.

    `setting`
        The page whose uid the site setting holds, for example
        `{ as: pagePath, setting: search.pageId }`. An unset setting gives no
        value.

..  confval:: integer
    :name: converter-integer

    A whole number. Other values are left out.

..  confval:: number
    :name: converter-number

    A number. Other values are left out.

..  confval:: boolean
    :name: converter-boolean

    `true` for a set checkbox, otherwise `false`.

..  confval:: present
    :name: converter-present

    `true` if the field has a value, that is, it is not empty, blank or `0`;
    otherwise `false`.

..  _converters-date:

Dates
=====

..  confval:: date
    :name: converter-date

    ISO 8601, from a timestamp or a date field, in the time zone of the
    installation (`$GLOBALS['TYPO3_CONF_VARS']['SYS']['phpTimeZone']`).

    `format`
        `datetime` (default) or `date`.

    `time`
        A field of the same record with the time of day in seconds since
        midnight, as TYPO3 time fields store it. A time of 0 counts as not set
        and leaves the property out. Only with `datetime`.

    `fallback`
        A field of the same record that is read when the own field holds no
        date.

    `pattern`
        An `ICU date pattern
        <https://unicode-org.github.io/icu/userguide/format_parse/datetime/#date-field-symbol-table>`__,
        for example `dd.MM.yy`, `EEEE` (weekday) or `HH:mm 'Uhr'` (text in
        single quotes is kept). The date is formatted in the locale of the
        record's language instead of ISO 8601. One pattern for all languages,
        or a map from language codes to patterns, with `*` for the other
        languages; a language without a pattern leaves the property out.
        `time` and `fallback` apply as without a pattern. Not together with
        `format`.

..  _converters-formatted:

Raw and formatted values
------------------------

Templates written for TYPO3 often read values that are already formatted.
Map the field twice: once raw, for searching, sorting and comparing, and once
formatted, under the key the template reads.

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    data:
      startDate: { field: start_date, as: date, format: date }
      startDateText: { field: start_date, as: date, pattern: dd.MM.yy }
      startDay: { field: start_date, as: date, pattern: EEEE }
      startTimeText:
        field: start_date
        as: date
        time: start_time
        pattern: { de: "HH:mm 'Uhr'", '*': 'h:mm a' }
      files:
        field: media
        as: files
        data:
          bytes: { field: size, as: integer }
          size: { field: size, as: fileSize }

A German page gets for example `startDate: "2026-10-16"`,
`startDateText: "16.10.26"`, `startDay: "Freitag"`,
`startTimeText: "14:00 Uhr"` and the files `bytes: 526797`,
`size: "514,45 KB"`.

The language of a record is the site language of its language field. Records
of all languages, and records of tables without a language field, use the
site's default language. In the `data` of an image or file, the language of
the file reference counts.

..  _converters-shape:

Shape and choose values
=======================

..  confval:: object
    :name: converter-object

    An object of properties of the same record. It reads no field. `data` holds
    its properties, which may again be objects.

..  confval:: map
    :name: converter-map

    The entry of a table for the value, compared as text. An entry may be a
    list.

    `values`
        The table.

    `default`
        The result for other values. Without it, they are left out.

    `list: true`
        Looks up each comma-separated part and gives the list of the entries
        found.

..  confval:: flags
    :name: converter-flags

    The entries of the fields that have a value, as one list without repeats. It
    reads no field of its own. `values` holds field names with their entries,
    for example `{ hide_image: [picture, eventDate], hide_text: text }`.

..  confval:: flexform
    :name: converter-flexform

    A value of a FlexForm field.

    `path`
        The field name, for example `settings.limit`.

    `convert`
        The converter for the value, by name or with options.

..  confval:: siteSetting
    :name: converter-siteSetting

    The site setting named by `setting`, as a dotted path. It reads no field and
    gives a value on the site's root page and its translations only.

..  confval:: joinedList
    :name: converter-joinedList

    One list of the lists that the properties in `data` give, in their order,
    for a template that loops over values from several fields. It reads no
    field. A property that gives no list adds nothing:
    `{ as: joinedList, data: { title: { field: image, as: images }, more: { field: assets, as: images } } }`.

Templates often expect data in a shape the record does not have:

..  code-block:: yaml
    :caption: mapping.yaml (excerpt)

    data:
      # { headlineH1: { headline: "About us" } }
      pageTitle:
        as: object
        data:
          headlineH1: { as: object, data: { headline: title } }
      # "right" for 25, otherwise "above"
      modifier:
        field: imageorient
        as: map
        values: { 0: above, 25: right }
        default: above
      # ["email", "phone"] for 4, nothing for 0
      hide:
        field: layout
        as: map
        values: { 0: [], 1: [phone], 4: [email, phone] }
      hasText: { field: bodytext, as: present }

..  _converters-relations:

Related records
===============

..  confval:: records
    :name: converter-records

    The related records as a list of objects. `data` holds the properties of
    each record. For a translation, the related records are used in its
    language, see :ref:`translation-content`.

..  confval:: ids
    :name: converter-ids

    The Fortlet ids of the related records, in the order of the relation. Hidden
    records are left out. A folder or spacer gives the id of the nearest page
    above it that is not a folder or spacer, as its subpages appear below that
    page on the Fortlet site.

    `table`
        Reads the value as a comma-separated list of uids of this table, as
        FlexForms store it.

    `translated: true`
        For content in another language, gives the ids of the records in that
        language. Without it, the ids of the default-language records are given.

..  confval:: id
    :name: converter-id

    The first id that `ids` gives, with the same options.

..  confval:: siteSettingId
    :name: converter-siteSettingId

    The id of the record whose uid the site setting `setting` holds, of the
    table `table`, for every record of the site. A list gives its first entry.
    It reads no field and has the options of `ids`:
    `{ as: siteSettingId, setting: events.storagePages, table: pages }`.

..  confval:: contentAnchor
    :name: converter-contentAnchor

    The anchor of a content element, `c` and its uid in the default language,
    as TYPO3 names it and as links to it use: `c123`, also for its
    translations. It reads no field.

..  confval:: sectionMenu
    :name: converter-sectionMenu

    The links of a section menu, for a content element: the elements of its page
    marked to show in section menus, except section menus, in their order, each
    as `{url: '#c123', label: …}`. A translation lists its translated elements
    and the elements of all languages. It reads no field.

    `titleFields`
        The fields whose first filled value is the label; `[header]` by
        default.

    `excludeField`
        A field that is not `0` for elements to leave out, for example the
        parent field of a container extension.

..  confval:: selection
    :name: converter-selection

    A list of pages or items that the target picks at delivery. It reads no
    field. See :ref:`selections`.

..  _converters-files:

Images and files
================

..  confval:: image
    :name: converter-image

    An object for the first published file reference of the field. See
    :ref:`images` for the options `data`, `sizes`, `cropVariant` and
    `fileTypes`.

..  confval:: images
    :name: converter-images

    A list with an object for each published file reference.

..  confval:: file
    :name: converter-file

    As `image`, for files that are not shown as images, such as documents.

..  confval:: files
    :name: converter-files

    As `images`, for files that are not shown as images.

..  confval:: imageUrl
    :name: converter-imageUrl

    The address of a size of the image. `size` is a name from the image's
    `sizes`. Only in the `data` of an image; reads no field.

..  confval:: imageWidth
    :name: converter-imageWidth

    The width of a size, as `imageUrl`.

..  confval:: imageHeight
    :name: converter-imageHeight

    The height of a size, as `imageUrl`.

..  confval:: fileUrl
    :name: converter-fileUrl

    The address of the original file, for files of every type. Only in the
    `data` of an image or file; reads no field.

..  confval:: onlineMedia
    :name: converter-onlineMedia

    An object for the first published reference of the field to a video on a
    platform such as YouTube or Vimeo, with sizes of its preview image. Options
    `data`, `sizes`, `cropVariant`, `platforms` and `previewField`; see
    :ref:`online-media`.

..  confval:: embedUrl
    :name: converter-embedUrl

    The address of the video's player. Options `noCookie` (default `true`) and
    `parameters`. Only in the `data` of `onlineMedia`; reads no field.

..  confval:: mediaId
    :name: converter-mediaId

    The id of the video on its platform, as TYPO3 stores it (for unlisted Vimeo
    videos `<id>/<hash>`). Only in the `data` of `onlineMedia`.

..  confval:: mediaPlatform
    :name: converter-mediaPlatform

    The name of the video's platform: `youtube`, `vimeo`, ... Only in the
    `data` of `onlineMedia`.

..  confval:: fileSize
    :name: converter-fileSize

    A number of bytes as text with a unit, in the locale of the record's
    language, for example `514,45 KB` on a German page and `514.45 KB` on an
    English one. In the `data` of a file, map it from the field `size`. The
    number is given in the largest unit of base 1024 that keeps it at 1 or
    more, rounded half up to two decimals; bytes have no decimals. Values that
    are not a whole number of zero or more are left out. See
    :ref:`converters-formatted`.

    `decimals`
        Decimals for KB and larger units. Default: 2.

    `decimalSeparator`, `thousandsSeparator`
        Separators in place of those of the locale, for example
        `decimalSeparator: "."` for `514.45 KB` on German pages.

    `units`
        Six texts in place of `B, KB, MB, GB, TB, PB`, for example
        `[Byte, KiB, MiB, GiB, TiB, PiB]`.

..  _links:

Links
=====

Links in rich text and link fields are resolved for the Fortlet site:

*   pages of the same site become their path there, for example `/about/team`;
*   pages of other sites become their URLs;
*   files become their :ref:`address for the target <target-files-page>`;
*   external, mail and phone links stay as they are.

Links that cannot be resolved are removed, and their text is kept.
