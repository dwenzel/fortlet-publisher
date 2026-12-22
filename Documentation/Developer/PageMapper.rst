..  _own-page-mapper:

========================
Replace the page mapping
========================

The data of a page comes from the service
:php:`\Dwenzel\FortletPublisher\Mapping\PageMapper`. An installation can replace
it by its own implementation:

..  code-block:: yaml
    :caption: EXT:my_sitepackage/Configuration/Services.yaml (excerpt)

    services:
      Dwenzel\FortletPublisher\Mapping\PageMapper:
        alias: MyVendor\MySitepackage\Fortlet\MyPageMapper
        public: true

:php:`map()`
    Returns the :php:`PageDocument` of a page. It gets the target the page is
    sent to, since file addresses depend on it, and no target when a mapping is
    checked. It throws :php:`NotPublishable` if the page cannot be published.

:php:`isPublishable()`
    Says whether the page can be offered for publishing. It is called for
    context menus and must be cheap.

:php:`refusal()`
    Gives the reason why a page cannot be offered, or :php:`null`.

..  _file-usage:

Record the files a page uses
============================

The converters of the extension report the files and file reference fields they
read to the service
:php:`\Dwenzel\FortletPublisher\Mapping\FileUsageCollector`. Changes to these
files mark the page as edited.

An own mapper that does not use these converters reports no files. It can wrap
its mapping in :php:`FileUsageCollector::collect()`, report files and fields
with :php:`file()` and :php:`field()`, and pass the result as :php:`files` to
its :php:`PageDocument`.
