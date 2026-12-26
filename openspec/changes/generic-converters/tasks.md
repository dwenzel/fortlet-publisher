## 1. Registry

- [ ] 1.1 `ConverterRegistry`: built-in converters first, converters of other packages after them, so that an installation's converter replaces a built-in with the same name; unit test
- [ ] 1.2 Functional test: a test extension's converter named like a built-in wins

## 2. Converters without database access

- [ ] 2.1 `FirstTextConverter` (`fields`, reads no field) with unit tests
- [ ] 2.2 `ContentAnchorConverter` (default uid of `tt_content` records) with unit tests
- [ ] 2.3 `JoinedListConverter` (`data`, at least two parts) with unit tests
- [ ] 2.4 `HtmlTextConverter` (`softHyphen`) with unit tests
- [ ] 2.5 `LinkConverter` option `part` (`url`, `target`, `email`, `mailto`) with unit tests; `url` keeps the present result

## 3. Converters that read the site or the database

- [ ] 3.1 `LabelConverter` (`key`, `default`, language from `RecordLanguage`) with unit tests of the options and a functional test with a language file of a test extension
- [ ] 3.2 `PagePathConverter` (own page, `page: siteRoot`, `setting`) with functional tests, including a translation and a missing setting
- [ ] 3.3 `SiteSettingIdConverter` (extends `RelatedIdsConverter`, `setting`, `table`, first entry of a list) with functional tests
- [ ] 3.4 `SectionMenuConverter` (`titleFields`, `excludeField`; unknown fields reported when the mapping is checked) with functional tests for the default language and a translation

## 4. Documentation

- [ ] 4.1 `Documentation/Mapping/Converters.rst`: the new converters, `part` of `link`, and replacing a built-in by an own converter
- [ ] 4.2 `README.md` list of converters and `CHANGELOG.md`

## 5. Checks

- [ ] 5.1 Unit and functional tests, PHPStan, `openspec validate --strict`; no names of installations in files, tests or fixtures
