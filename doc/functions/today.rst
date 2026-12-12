``today``
=========

.. versionadded:: 3.32

    The ``today`` function was added in Twig 3.32.

The ``today`` function returns, as a ``\DateTimeImmutable``, the start of the
current day of a `PSR-20`_ clock in the timezone of the core extension:

.. code-block:: twig

    {% for entry in entries|filter(entry => entry.created_at >= today()) %}
        {{ entry.title }}
    {% endfor %}

The timezone of the core extension decides when a day starts: with
``Europe/Paris``, ``today()`` already returns the next day at 23:30 UTC.
If midnight occurs twice, ``today()`` returns the first occurrence. If midnight
is skipped, it returns the first valid time on that date.

.. note::

    The ``today`` function is part of the ``ClockExtension`` which is not
    installed by default. Install it first:

    .. code-block:: bash

        $ composer require twig/clock-extra

    Then, on Symfony projects, install the ``twig/extra-bundle``:

    .. code-block:: bash

        $ composer require twig/extra-bundle

    It passes the clock of the application when ``symfony/clock`` is
    installed, and the system time is used otherwise.

    Otherwise, add the extension explicitly on the Twig environment with any
    `PSR-20`_ clock::

        use Twig\Extra\Clock\ClockExtension;

        $twig = new \Twig\Environment(...);
        $twig->addExtension(new ClockExtension($clock));

.. _`PSR-20`: https://www.php-fig.org/psr/psr-20/
