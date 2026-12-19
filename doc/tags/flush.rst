``flush``
=========

The ``flush`` tag tells Twig to flush the output buffer:

.. code-block:: twig

    {% flush %}

.. note::

    Internally, Twig uses the PHP `flush`_ function. When the template is
    streamed with the ``use_yield`` option enabled, the tag also yields a
    ``Twig\Flush`` instance (see :ref:`streaming templates
    <streaming-templates>`).

.. _`flush`: https://www.php.net/flush
