``raw``
=======

The ``raw`` filter marks the value as being "safe", which means that in an
environment with automatic escaping enabled this variable will not be escaped
when it is printed:

.. code-block:: twig

    {% autoescape %}
        {{ var|raw }} {# var won't be escaped #}
    {% endautoescape %}

In Twig 4, the marking is sticky: the value stays safe when it is assigned to
a variable, passed to an included template or a macro, or filtered by a filter
that preserves safe values like ``trim`` (with its default character mask) or
``default``:

.. code-block:: twig

    {% autoescape %}
        {% set safe = var|raw %}
        {{ safe }} {# won't be escaped #}

        {{ var|raw|trim }} {# won't be escaped #}
        {{ var|raw|default('') }} {# won't be escaped #}
    {% endautoescape %}

Filters that build a new string, like ``upper``, drop the marking. Apply
``raw`` as the last filter in that case:

.. code-block:: twig

    {% autoescape %}
        {{ var|raw|upper }} {# will be escaped #}
        {{ var|upper|raw }} {# won't be escaped #}
    {% endautoescape %}
