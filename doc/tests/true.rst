``true``
========

.. versionadded:: 3.32

    The strict ``true`` test was introduced in Twig 3.32.

``true`` returns ``true`` if the variable is the ``true`` boolean. This is
equivalent to ``=== true`` in PHP:

.. code-block:: twig

    {% if user.active is true %}
        the user is active
    {% endif %}

.. note::

    A value that is only truthy, like ``1`` or ``'yes'``, does not pass this
    test; use the value directly in the condition to check its truthiness
    (``{% if user.active %}``).
