..  _own-converter:

===============
Add a converter
===============

A converter implements
:php:`\Dwenzel\FortletPublisher\Mapping\Converter\Converter`:

..  code-block:: php
    :caption: EXT:my_sitepackage/Classes/Fortlet/UppercaseConverter.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MySitepackage\Fortlet;

    use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
    use Dwenzel\FortletPublisher\Mapping\Converter\ConversionContext;
    use Dwenzel\FortletPublisher\Mapping\Converter\Converter;
    use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;

    final class UppercaseConverter implements Converter
    {
        public function name(): string
        {
            return 'uppercase';
        }

        public function validate(
            PropertyMapping $property,
            ConverterRegistry $converters,
        ): array {
            return [];
        }

        public function convert(
            mixed $value,
            PropertyMapping $property,
            ConversionContext $context,
        ): ?string {
            return is_string($value) ? mb_strtoupper($value) : null;
        }
    }

..  code-block:: yaml
    :caption: Use in the mapping file

    data:
      code: { field: subheader, as: uppercase }

:php:`validate()`
    Returns the problems with the further options of the property, each as a
    sentence. They are reported when the mapping file is read.

:php:`convert()`
    Returns the value. :php:`null`, an empty string and an empty array mean "no
    value", and the property is left out.

A converter with the name of a built-in converter replaces it for all mappings
of the installation.

A converter that computes its value without a field of its own also implements
:php:`\Dwenzel\FortletPublisher\Mapping\Converter\ReadsNoField`. Properties
using it then name no field.

..  _conversion-context:

The context
===========

The :php:`ConversionContext` holds the :php:`table`, the :php:`record`, the
:php:`site` and the :php:`target` the data is mapped for. There is no target
when a mapping file is checked. Its methods give access to the mapping:

:php:`convert()`
    Converts a value with another converter.

:php:`mapNested()`
    Maps further properties of the same record.

:php:`mapData()`
    Maps properties of another record with all converters, images included, for
    example the header data of a section's root page.

A converter that formats its value in the record's language, as `date` with
`pattern` and `fileSize` do, gets the language from
:php:`\Dwenzel\FortletPublisher\Mapping\Converter\RecordLanguage`:
:php:`RecordLanguage::of($context)` returns the site language,
:php:`locale()` the ICU locale (for example `de_DE`) and :php:`code()` the
language code (`de`).
