``raw``
=======

The ``raw`` filter marks the value as being "safe", which means that in an
environment with automatic escaping enabled this variable will not be escaped:

.. code-block:: twig

    {% autoescape %}
        {{ var|raw }} {# var won't be escaped #}
    {% endautoescape %}

The value stays safe when it is assigned to a variable, or passed to a template
or a macro:

.. code-block:: twig

    {% autoescape %}
        {% set content = var|raw %}
        {{ content }} {# won't be escaped #}

        {# content won't be escaped in card.html.twig #}
        {{ include('card.html.twig', {content: var|raw}) }}
    {% endautoescape %}

.. caution::

    The value is safe for all escaping strategies, so it won't be escaped in a
    JavaScript string or in an HTML attribute value either. Escape it explicitly
    there with the :doc:`escape<escape>` filter and the strategy of the context,
    like ``escape('js')`` in a JavaScript string.

Most filters that create a new string, like ``upper`` or ``replace``, return a
value that is not safe anymore. Apply ``raw`` after them:

.. code-block:: twig

    {% autoescape %}
        {{ var|raw|upper }} {# will be escaped #}
        {{ var|upper|raw }} {# won't be escaped #}
    {% endautoescape %}

The ``default`` filter, and the ``trim`` filter when it is used without a
character mask, keep the value safe.

.. versionadded:: 4.0

    Before Twig 4.0, the value was only safe when ``raw`` was the last filter of
    the printed expression. When upgrading, check the templates that assign,
    pass, or filter the result of ``raw``, as the value may no longer be
    escaped.

.. note::

    Only strings and other scalar values stay safe. Arrays and objects are
    returned unchanged: ``{{ object|raw }}`` is not escaped, but the object is
    escaped when it is assigned to a variable and printed later.
