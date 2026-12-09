``now``
=======

.. versionadded:: 3.32

    The ``now`` function was added in Twig 3.32.

The ``now`` function returns, as a ``\DateTimeImmutable``, the current time of
a `PSR-20`_ clock in the timezone of the core extension:

.. code-block:: html+twig

    {% if invoice.due_at < now() %}
        Overdue
    {% endif %}

    {{ now()|date('Y-m-d H:i') }}

Unlike ``date()`` and ``"now"|date``, which read the system time, ``now`` reads
the clock your PHP code reads. A clock frozen in a test freezes the templates
too, and a single request never sees two different "now".

.. note::

    The ``now`` function is part of the ``ClockExtension`` which is not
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

.. seealso::

    :doc:`today<today>`

.. _`PSR-20`: https://www.php-fig.org/psr/psr-20/
