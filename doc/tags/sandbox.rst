``sandbox``
===========

.. warning::

    The ``sandbox`` tag is deprecated as of Twig 3.15.
    Use the ``Twig\Sandbox\Sandbox`` class instead (see the
    :doc:`sandbox<../sandbox>` chapter).

The ``sandbox`` tag can be used to enable the sandboxing mode for an included
template, when sandboxing is not enabled globally for the Twig environment:

.. code-block:: twig

    {% sandbox %}
        {% include 'user.html.twig' %}
    {% endsandbox %}

.. warning::

    The ``sandbox`` tag is only available when the sandbox extension is
    enabled (see the :doc:`Twig for Developers<../api>` chapter).

.. warning::

    The ``sandbox`` tag isn't safe when templates of the same environment are
    rendered concurrently in one process, like in fibers or in an asynchronous
    server. While a template is included in a ``sandbox`` tag, every other
    template rendered by the environment is sandboxed too. Use the
    ``Twig\Sandbox\Sandbox`` class instead.

.. note::

    The ``sandbox`` tag can only be used to sandbox an include tag and it
    cannot be used to sandbox a section of a template. The following example
    won't work:

    .. code-block:: twig

        {% sandbox %}
            {% for i in 1..2 %}
                {{ i }}
            {% endfor %}
        {% endsandbox %}
