``false``
=========

.. versionadded:: 3.32

    The ``false`` test was introduced in Twig 3.32.

``false`` returns ``true`` if the variable is the ``false`` boolean. This is
equivalent to ``=== false`` in PHP:

.. code-block:: twig

    {% if user.active is false %}
        the user has been deactivated
    {% endif %}

.. note::

    A value that is only falsy, like ``0``, ``''``, ``[]``, or ``null``, does
    not pass this test; use the ``not`` operator to check its falsiness
    (``{% if not user.active %}``).
