``format_number_range``
=======================

.. versionadded:: 3.33

    The ``format_number_range`` filter was added in Twig 3.33.

.. note::

    The ``format_number_range`` filter requires the ``IntlNumberRangeFormatter`` class, which is available since PHP 8.6.

The ``format_number_range`` filter formats two numbers as a single, locale-aware range:

.. code-block:: twig

    {# en: 1,500–2,500 #}
    {{ 1500|format_number_range(2500) }}

Pass an `ICU number skeleton`_ to choose how the numbers are formatted, for example as prices or as measurements:

.. code-block:: twig

    {# en: €9.99 – €19.99 #}
    {{ 9.99|format_number_range(19.99, 'currency/EUR', locale: 'en') }}

    {# fr: 9,99–19,99 € #}
    {{ 9.99|format_number_range(19.99, 'currency/EUR', locale: 'fr') }}

    {# en: 25–35 years #}
    {{ 25|format_number_range(35, 'unit/year unit-width-full-name', locale: 'en') }}

The list of supported collapses, which decide what is displayed only once when both numbers share it:

* ``auto``: Follows the rules of the locale (default)::

        {# en: 1.5K – 2.5K km #}
        {{ 1500|format_number_range(2500, 'compact-short unit/kilometer', collapse: 'auto', locale: 'en') }}

* ``none``: Repeats everything::

        {# en: 1.5K km – 2.5K km #}
        {{ 1500|format_number_range(2500, 'compact-short unit/kilometer', collapse: 'none', locale: 'en') }}

* ``unit``: Displays the unit once::

        {# en: 1.5K – 2.5K km #}
        {{ 1500|format_number_range(2500, 'compact-short unit/kilometer', collapse: 'unit', locale: 'en') }}

* ``all``: Displays everything once, which can be ambiguous::

        {# en: 1.5–2.5K km #}
        {{ 1500|format_number_range(2500, 'compact-short unit/kilometer', collapse: 'all', locale: 'en') }}

The list of supported identity fallbacks, which decide what is displayed when both numbers are the same once rounded:

* ``single_value``: The number alone (default)::

        {# en: 30 km #}
        {{ 29.9|format_number_range(30.1, 'unit/kilometer precision-integer', identityFallback: 'single_value', locale: 'en') }}

* ``approximately_or_single_value``: An approximation, or the number alone when both were already the same before rounding::

        {# en: ~30 km #}
        {{ 29.9|format_number_range(30.1, 'unit/kilometer precision-integer', identityFallback: 'approximately_or_single_value', locale: 'en') }}

* ``approximately``: Always an approximation::

        {# en: ~30 km #}
        {{ 30|format_number_range(30, 'unit/kilometer', identityFallback: 'approximately', locale: 'en') }}

* ``range``: A range between the same two numbers::

        {# en: 30–30 km #}
        {{ 30|format_number_range(30, 'unit/kilometer', identityFallback: 'range', locale: 'en') }}

By default, the filter uses the current locale. You can pass it explicitly::

    {# de: 1.500–2.500 #}
    {{ 1500|format_number_range(2500, locale: 'de') }}

.. note::

    The ``format_number_range`` filter is part of the ``IntlExtension`` which is not installed by default. Install it first:

    .. code-block:: sh

        $ composer require twig/intl-extra

    Then, on Symfony projects, install the ``twig/extra-bundle``:

    .. code-block:: sh

        $ composer require twig/extra-bundle

    Otherwise, add the extension explicitly on the Twig environment::

        use Twig\Extra\Intl\IntlExtension;

        $twig = new \Twig\Environment(...);
        $twig->addExtension(new IntlExtension());

Arguments
---------

* ``end``: The end of the range, the filtered number being its start
* ``skeleton``: The ICU number skeleton used for both numbers
* ``collapse``: What to display only once
* ``identityFallback``: What to display when both numbers are the same once rounded
* ``locale``: The locale code as defined in `RFC 5646`_

.. _ICU number skeleton: https://unicode-org.github.io/icu/userguide/format_parse/numbers/skeletons.html
.. _RFC 5646: https://www.rfc-editor.org/info/rfc5646
