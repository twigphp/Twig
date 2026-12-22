Deprecated Features
===================

This document lists deprecated features in Twig 3.x. Deprecated features are
kept for backward compatibility and removed in the next major release (a
feature that was deprecated in Twig 3.x is removed in Twig 4.0). Read the
:doc:`backward compatibility promise <backward_compatibility>` to learn what
minor releases can change.

Classes
-------

* The ``Twig\Markup`` class is considered final as of Twig 3.28 and will be
  final in Twig 4.0. Use ``Twig\Markup`` directly instead of extending it.

* The ``Twig\Node\MacroNode`` class is considered final as of Twig 3.29 and
  will be final in Twig 4.0. Note that macros are compiled as closures stored
  in a per-template registry as of Twig 3.29, so overriding
  ``MacroNode::compile()`` based on the previous contract (emitting a
  ``macro_``-prefixed method) is not supported anymore.

Functions
---------

* The ``twig_test_iterable`` function is deprecated; use the native PHP
  ``is_iterable`` function instead.

* The ``attribute`` function is deprecated as of Twig 3.15. Use the ``.``
  operator instead and wrap the name with parenthesis:

  .. code-block:: twig

    {# before #}
    {{ attribute(object, method) }}
    {{ attribute(object, method, arguments) }}
    {{ attribute(array, item) }}

    {# after #}
    {{ object.(method) }}
    {{ object.(method)(arguments) }}
    {{ array[item] }}

  Note that it won't be removed in 4.0 to allow a smoother upgrade path.

Extensions
----------

* All functions defined in Twig extensions are marked as internal as of Twig
  3.9.0, and will be removed in Twig 4.0. They have been replaced by internal
  methods on their respective extension classes.

  If you were using the ``twig_escape_filter()`` function in your code, use
  ``$env->getRuntime(EscaperRuntime::class)->escape()`` instead.

* The following methods from ``Twig\Extension\EscaperExtension`` are
  deprecated: ``setEscaper()``, ``getEscapers()``, ``setSafeClasses``,
  ``addSafeClasses()``. Use the same methods on the
  ``Twig\Runtime\EscaperRuntime`` class instead:
  
  Before:
  ``$twig->getExtension(EscaperExtension::class)->METHOD();``
  
  After:
  ``$twig->getRuntime(EscaperRuntime::class)->METHOD();``

Nodes
-----

* The "tag" constructor parameter of the ``Twig\Node\Node`` class is deprecated
  as of Twig 3.12 as the tag is now automatically set by the Parser when
  needed.

* The following ``Twig\Node\Node`` methods will take a string or an integer
  (instead of just a string) in Twig 4.0 for their "name" argument:
  ``getNode()``, ``hasNode()``, ``setNode()``, ``removeNode()``, and
  ``deprecateNode()``.

* Not passing a ``BodyNode`` instance as the body of a ``ModuleNode`` or
  ``MacroNode`` constructor is deprecated as of Twig 3.12.

* Not passing a ``MacrosNode`` instance as the macros of a ``ModuleNode``
  constructor is deprecated as of Twig 3.29.

* Not passing the ``$usedTests`` argument to
  ``Twig\Node\CheckSecurityNode::__construct()`` is deprecated as of Twig
  3.28; the argument will be required in 4.0.

* Returning ``null`` from ``TokenParserInterface::parse()`` is deprecated as of
  Twig 3.12 (as forbidden by the interface).

* The second argument of the
  ``Twig\Node\Expression\CallExpression::compileArguments()`` method is
  deprecated.

* The ``Twig\Node\Expression\NameExpression::isSimple()`` and
  ``Twig\Node\Expression\NameExpression::isSpecial()`` methods are deprecated as
  of Twig 3.11 and will be removed in Twig 4.0.

* The ``filter`` node of ``Twig\Node\Expression\FilterExpression`` is
  deprecated as of Twig 3.12 and will be removed in 4.0. Use the ``filter``
  attribute instead to get the filter:

  Before:
  ``$node->getNode('filter')->getAttribute('value')``

  After:
  ``$node->getAttribute('twig_callable')->getName()``

* Passing a name to ``Twig\Node\Expression\FunctionExpression``,
  ``Twig\Node\Expression\FilterExpression``, and
  ``Twig\Node\Expression\TestExpression`` is deprecated as of Twig 3.12.
  As of Twig 4.0, you need to pass a ``TwigFunction``, ``TwigFilter``, or
  ``TestFilter`` instead.

  Let's take a ``FunctionExpression`` as an example.

  If you have a node that extends ``FunctionExpression`` and if you don't
  override the constructor, you don't need to do anything. But if you override
  the constructor, then you need to change the type hint of the name and mark
  the constructor with the ``Twig\Attribute\FirstClassTwigCallableReady`` attribute.

  Before::

      class NotReadyFunctionExpression extends FunctionExpression
      {
          public function __construct(string $function, Node $arguments, int $lineno)
          {
              parent::__construct($function, $arguments, $lineno);
          }
      }

      class NotReadyFilterExpression extends FilterExpression
      {
          public function __construct(Node $node, ConstantExpression $filter, Node $arguments, int $lineno)
          {
              parent::__construct($node, $filter, $arguments, $lineno);
          }
      }

      class NotReadyTestExpression extends TestExpression
      {
          public function __construct(Node $node, string $test, ?Node $arguments, int $lineno)
          {
              parent::__construct($node, $test, $arguments, $lineno);
          }
      }

  After::

      class ReadyFunctionExpression extends FunctionExpression
      {
          #[FirstClassTwigCallableReady]
          public function __construct(TwigFunction|string $function, Node $arguments, int $lineno)
          {
              parent::__construct($function, $arguments, $lineno);
          }
      }

      class ReadyFilterExpression extends FilterExpression
      {
          #[FirstClassTwigCallableReady]
          public function __construct(Node $node, TwigFilter|ConstantExpression $filter, Node $arguments, int $lineno)
          {
              parent::__construct($node, $filter, $arguments, $lineno);
          }
      }

      class ReadyTestExpression extends TestExpression
      {
          #[FirstClassTwigCallableReady]
          public function __construct(Node $node, TwigTest|string $test, ?Node $arguments, int $lineno)
          {
              parent::__construct($node, $test, $arguments, $lineno);
          }
      }

* The following ``Twig\Node\Expression\FunctionExpression`` attributes are
  deprecated as of Twig 3.12: ``needs_charset``,  ``needs_environment``,
  ``needs_context``,  ``arguments``,  ``callable``,  ``is_variadic``,
  and ``dynamic_name``.

* The following ``Twig\Node\Expression\FilterExpression`` attributes are
  deprecated as of Twig 3.12: ``needs_charset``,  ``needs_environment``,
  ``needs_context``,  ``arguments``,  ``callable``,  ``is_variadic``,
  and ``dynamic_name``.

* The following ``Twig\Node\Expression\TestExpression`` attributes are
  deprecated as of Twig 3.12: ``arguments``,  ``callable``,  ``is_variadic``,
  and ``dynamic_name``.

* The ``MethodCallExpression`` class is deprecated as of Twig 3.15, use
  ``MacroReferenceExpression`` instead.

* The ``Twig\Node\Expression\Variable\TemplateVariable`` and
  ``Twig\Node\Expression\Variable\AssignTemplateVariable`` classes are
  deprecated as of Twig 3.29; use ``MacroVariable`` and
  ``AssignMacroVariable`` instead.

* The ``Twig\Node\Expression\TempNameExpression`` class is deprecated as of
  Twig 3.15; use ``Twig\Node\Expression\Variable\LocalVariable`` instead.

* The ``Twig\Node\Expression\NameExpression`` class is deprecated as of Twig
  3.15; use ``Twig\Node\Expression\Variable\ContextVariable`` instead.

* The ``Twig\Node\Expression\AssignNameExpression`` class is deprecated as of
  Twig 3.15; use ``Twig\Node\Expression\Variable\AssignContextVariable``
  instead.

* Node implementations that use ``echo`` or ``print`` should use ``yield``
  instead; all Node implementations should use the
  ``#[\Twig\Attribute\YieldReady]`` attribute on their class once they've been
  made ready for ``yield``; the ``use_yield`` Environment option can be turned
  on when all nodes use the ``#[\Twig\Attribute\YieldReady]`` attribute.

 * The ``Twig\Node\InlinePrint`` class is deprecated as of Twig 3.16 with no
   replacement.

 * The ``Twig\Node\Expression\NullCoalesceExpression`` class is deprecated as
   of Twig 3.17, use ``Twig\Node\Expression\Binary\NullCoalesceBinary``
   instead.

 * The ``Twig\Node\Expression\ConditionalExpression`` class is deprecated as of
   Twig 3.17, use ``Twig\Node\Expression\Ternary\ConditionalTernary`` instead.

 * The ``is_defined_test`` attribute is deprecated as of Twig 3.21, use
   ``Twig\Node\Expression\SupportDefinedTestInterface`` instead.

* Instantiating ``Twig\Node\Node`` directly is deprecated as of Twig 3.15. Use
  ``EmptyNode`` or ``Nodes`` instead depending on the use case. The
  ``Twig\Node\Node`` class will be abstract in Twig 4.0.

* Not passing ``AbstractExpression`` arguments to the following ``Node`` class
  constructors is deprecated as of Twig 3.15:

  * ``AbstractBinary``
  * ``AbstractUnary``
  * ``BlockReferenceExpression``
  * ``TestExpression``
  * ``DefinedTest``
  * ``FilterExpression``
  * ``RawFilter``
  * ``DefaultFilter``
  * ``InlinePrint``
  * ``NullCoalesceExpression``

Node Visitors
-------------

* The ``Twig\NodeVisitor\AbstractNodeVisitor`` class is deprecated, implement the
  ``Twig\NodeVisitor\NodeVisitorInterface`` interface instead.

* The ``Twig\NodeVisitor\OptimizerNodeVisitor::OPTIMIZE_RAW_FILTER`` and the
  ``Twig\NodeVisitor\OptimizerNodeVisitor::OPTIMIZE_TEXT_NODES`` options are
  deprecated as of Twig 3.12 and will be removed in Twig 4.0; they don't do
  anything anymore.

Parser
------

* The following methods from ``Twig\Parser`` are deprecated as of Twig 3.12:
  ``getBlockStack()``, ``hasBlock()``, ``getBlock()``, ``hasMacro()``,
  ``hasTraits()``, ``getParent()``.

* Passing ``null`` to ``Twig\Parser::setParent()`` is deprecated as of Twig
  3.12.

* Passing a non-``AbstractExpression`` node to ``Twig\Parser::setParent()`` is
  deprecated as of Twig 3.24; the method will require an ``AbstractExpression``
  instance in Twig 4.0.

* Passing non-``AbstractExpression`` nodes to
  ``Twig\Node\Expression\Binary\MatchesBinary`` constructor is deprecated as of
  Twig 3.24; the constructor will require an ``AbstractExpression`` instance in Twig
  4.0.

* The ``Twig\Parser::getExpressionParser()`` method is deprecated as of Twig
  3.21, use ``Twig\Parser::parseExpression()`` instead.

* The ``Twig\ExpressionParser`` class is deprecated as of Twig 3.21:

  * ``parseExpression()``, use ``Parser::parseExpression()``
  * ``parsePrimaryExpression()``, use ``Parser::parseExpression()``
  * ``parseStringExpression()``, use ``Parser::parseExpression()``
  * ``parseHashExpression()``, use ``Parser::parseExpression()``
  * ``parseMappingExpression()``, use ``Parser::parseExpression()``
  * ``parseArrayExpression()``, use ``Parser::parseExpression()``
  * ``parseSequenceExpression()``, use ``Parser::parseExpression()``
  * ``parsePostfixExpression``
  * ``parseSubscriptExpression``
  * ``parseFilterExpression``
  * ``parseFilterExpressionRaw``
  * ``parseArguments()``, use ``Twig\ExpressionParser\Infix\ArgumentsTrait::parseNamedArguments()``
  * ``parseAssignmentExpression``, use ``AbstractTokenParser::parseAssignmentExpression``
  * ``parseMultitargetExpression``
  * ``parseOnlyArguments()``, use ``Twig\ExpressionParser\Infix\ArgumentsTrait::parseNamedArguments()``

Token
-----

* Not passing a ``Source`` instance to ``Twig\TokenStream`` constructor is
  deprecated as of Twig 3.16.

* The ``Token::getType()`` method is deprecated as of Twig 3.19, use
  ``Token::test()`` instead.

* The ``Token::ARROW_TYPE`` constant is deprecated as of Twig 3.21, the arrow
  ``=>`` is now an operator (``Token::OPERATOR_TYPE``).

* The ``Token::PUNCTUATION_TYPE`` with values ``(``, ``[``, ``|``, ``.``,
  ``?``, or ``?:`` are now of the ``Token::OPERATOR_TYPE`` type.

Templates
---------

* The method ``Template::loadTemplate()`` is deprecated.
* Passing ``Twig\Template`` instances to Twig public API is deprecated (like
  in ``Environment::resolveTemplate()`` and ``Environment::load()``); pass
  instances of ``Twig\TemplateWrapper`` instead.

* Using a ``macro``, ``extends``, or ``use`` tag outside the root of a template
  (for instance nested under an ``if`` or inside a ``block`` or ``macro``) is
  deprecated as of Twig 3.28 and will throw in Twig 4.0. These tags have a
  global effect on the template and must be declared at the root of its body.

* Printing content produced under an escaping strategy in a context using
  another one is deprecated as of Twig 3.33; such content will be escaped in
  Twig 4.0. This covers content captured with ``{% set %}``, the result of a
  macro, and the result of the ``include()`` and ``include_only()`` functions.
  Content escaped for one context is not escaped for another one, so Twig can
  only print it as is in a context using the strategy it was produced with.
  Content produced without escaping, by a ``.txt.twig`` template using the
  ``name`` strategy or under ``{% autoescape false %}`` for instance, is not
  safe in any autoescaped context.

  To get the Twig 4.0 behavior now, escape the content explicitly for the
  context it is printed in:

  .. code-block:: twig

    {# a plain text fragment printed in an HTML context #}
    {{ include('fragment.txt.twig')|escape('html') }}

  To print the content as is, both the producing and the printing side must
  agree on the strategy.

  On the printing side, declare the context with an ``autoescape`` tag, which
  Twig cannot infer from the surrounding markup:

  .. code-block:: html+twig

    {# before, in an HTML template: a JavaScript fragment printed in an HTML context #}
    <script>{{ include('fragment.js.twig') }}</script>

    {# after: the content of the script element is declared as a JavaScript context #}
    <script>{% autoescape 'js' %}{{ include('fragment.js.twig') }}{% endautoescape %}</script>

  Keep the ``<script>`` tags outside of the ``autoescape`` tag: they are HTML,
  and a template entirely wrapped in ``{% autoescape 'js' %}`` is considered to
  be a JavaScript fragment.

  On the producing side, the content carries the strategy of the template that
  rendered it, so ``fragment.js.twig`` must be produced with ``js``. Wrap its
  whole body in an ``autoescape`` tag:

  .. code-block:: twig

    {# fragment.js.twig #}
    {% autoescape 'js' %}var x = {{ value }};{% endautoescape %}

  Setting the ``autoescape`` environment option to ``name`` does it for every
  template at once, by guessing the strategy from the template name.

  Otherwise, produce the content in the context where it is printed, print it
  with the ``raw`` filter when you know it is safe there, or mark a value coming
  from PHP as safe explicitly with
  ``new \Twig\Markup($content, $charset, ['js'])``.

  The ``block()`` and ``parent()`` functions are not covered: their result stays
  safe for every strategy.

Macros
------

* Defining a macro more than once in the same template is deprecated as of Twig
  3.29 and will throw a ``SyntaxError`` in Twig 4.0. Give each macro a unique
  name.

* Passing more arguments to a macro than it declares is deprecated as of Twig
  3.29 and will throw in Twig 4.0. Declare an explicit variadic argument
  (``{% macro foo(a, ...rest) %}``) to accept extra positional and named
  arguments instead of relying on the implicit ``varargs`` variable.

* Passing an unknown named argument to a macro is deprecated as of Twig 3.29 and
  will throw in Twig 4.0. Declare an explicit variadic argument to accept it.

* Omitting parentheses when calling a macro (e.g. ``macros.input`` or
  ``macros.(name)``) is deprecated as of Twig 3.29 and will throw a
  ``SyntaxError`` in Twig 4.0. Add parentheses after the macro name (e.g.
  ``macros.input()`` or ``macros.(name)()``).

* Using parentheses when testing a macro with the ``defined`` test (e.g.
  ``macros.input() is defined``) is deprecated as of Twig 3.29 and will throw a
  ``SyntaxError`` in Twig 4.0. The test checks the macro itself, not a call, so
  remove the parentheses after the macro name (e.g.
  ``macros.input is defined``).

* Calling a macro without a value for an argument that has no default value is
  deprecated as of Twig 3.29; such an argument will be required in Twig 4.0
  (today it silently defaults to ``null``). To keep an argument optional, give
  it an explicit default value (e.g. ``{% macro input(name, value = null) %}``).

* Calling a macro (or testing it with the ``defined`` test) with a name whose
  case differs from its definition (e.g. calling ``input`` as ``INPUT``) is
  deprecated as of Twig 3.29; macro names will be case-sensitive in Twig 4.0.
  Use the name exactly as defined.

* Resolving a macro through a ``macro_``-prefixed name (e.g. via a
  ``Twig\Node\Expression\MacroReferenceExpression`` node built with
  ``macro_input``) is deprecated as of Twig 3.29 and will not resolve in Twig
  4.0; pass the bare macro name instead.

Filters
-------

* The ``spaceless`` filter is deprecated as of Twig 3.12 and will be removed in
  Twig 4.0.

* Passing a traversable that yields keys other than integers and strings (like
  ``null``, booleans, or floats) to the ``merge`` filter, or to the ``reverse``
  filter without ``preserve_keys``, is deprecated as of Twig 3.32. Such keys are
  converted like PHP array keys in Twig 3.x and are not supported in Twig 4.0.

Sandbox
-------

* Having the ``extends`` and ``use`` tags allowed by default in a sandbox is
  deprecated as of Twig 3.12. You will need to explicitly allow them if needed
  in 4.0. To opt-in to the 4.0 behavior now (so the tags need to be
  allow-listed or get rejected), enable strict mode on the security policy by
  calling ``$policy->setStrict(true)``.

* Having the ``parent``, ``block``, and ``attribute`` functions allowed by
  default in a sandbox is deprecated as of Twig 3.27. You will need to
  explicitly allow them if needed in 4.0. The same ``setStrict(true)`` toggle
  on ``Twig\Sandbox\SecurityPolicy`` opts-in to the 4.0 behavior for these
  functions too.

* Not implementing the ``isAlwaysAllowedInSandbox()`` method in
  ``Twig\TwigCallableInterface`` implementations (``TwigFilter``,
  ``TwigFunction``, ``TwigTest``) and in
  ``Twig\TokenParser\TokenParserInterface`` implementations is deprecated as
  of Twig 3.28. This method will be added to both interfaces in Twig 4.0. It
  returns ``true`` when the filter, function, test, or tag is always allowed
  in a sandboxed template, regardless of the security policy allow-list.
  Custom callables extending ``Twig\AbstractTwigCallable`` and custom token
  parsers extending ``Twig\TokenParser\AbstractTokenParser`` inherit a
  default implementation that returns ``false``.

* Having the ``constant`` test and user-defined tests always allowed by default
  in a sandbox is deprecated as of Twig 3.28. You will need to explicitly allow
  them via the new ``allowedTests`` parameter of ``Twig\Sandbox\SecurityPolicy``
  (or via ``setAllowedTests()``) in 4.0. The same ``setStrict(true)`` toggle
  opts-in to the 4.0 behavior for tests too. The other built-in tests
  (``empty``, ``defined``, ``even``, ``same as``, ``iterable``, etc.) are
  flagged as always allowed and do not trigger this deprecation.

* Not declaring a 4th ``array $tests`` argument in
  ``Twig\Sandbox\SecurityPolicyInterface::checkSecurity()`` implementations is
  deprecated as of Twig 3.28. The argument will be part of the interface
  signature in 4.0.

* Not passing the ``$tests`` argument to
  ``Twig\Sandbox\SecurityPolicy::checkSecurity()`` is deprecated as of Twig
  3.28; it will be required in 4.0.

* Passing a ``Twig\Source`` as the 4th argument of
  ``Twig\Extension\SandboxExtension::checkSecurity()`` is deprecated as of
  Twig 3.28. The 4th argument is now an ``array`` of tests; pass the source
  as the 5th argument instead.

* The ``Twig\Sandbox\SourcePolicyInterface`` interface is deprecated as of Twig
  3.27.0 with no replacement. Passing an instance to the
  ``Twig\Extension\SandboxExtension`` constructor triggers a deprecation.

* Deprecate the ``sandbox`` tag, use the ``Twig\Sandbox\Sandbox`` class
  instead:

  Before:

  .. code-block:: twig

    {% sandbox %}
      {% include 'user_defined.html.twig' %}
    {% endsandbox %}

  After::

    echo $sandbox->render('user_defined.html.twig');

* The ``Twig\Extension\SandboxExtension`` class is marked as internal as of
  Twig 3.29 and should not be used directly anymore (no runtime deprecation is
  triggered); use the ``Twig\Sandbox\Sandbox`` class to render untrusted
  templates instead.

* The ``sandboxed`` argument of the ``include`` function is deprecated as of
  Twig 3.29. Render the untrusted template with the ``Twig\Sandbox\Sandbox``
  class from PHP or the
  :doc:`render_sandboxed() function <functions/render_sandboxed>` from a
  trusted Twig template instead.

* The ``enableSandbox()``, ``disableSandbox()``, and ``isSandboxedGlobally()``
  methods of ``Twig\Extension\SandboxExtension`` are deprecated as of Twig
  3.29 with no replacement: a ``Twig\Sandbox\Sandbox`` has no state to toggle.

Testing Utilities
-----------------

* Implementing the data provider method ``Twig\Test\NodeTestCase::getTests()``
  is deprecated as of Twig 3.13. Instead, implement the static data provider
  ``provideTests()``.

* In order to make their functionality available for static data providers, the
  helper methods ``getVariableGetter()`` and ``getAttributeGetter()`` on
  ``Twig\Test\NodeTestCase`` have been deprecated. Call the new methods
  ``createVariableGetter()`` and ``createAttributeGetter()`` instead.

* The method ``Twig\Test\NodeTestCase::getEnvironment()`` is considered final
  as of Twig 3.13. If you want to override how the Twig environment is
  constructed, override ``createEnvironment()`` instead.

* The method ``getFixturesDir()`` on ``Twig\Test\IntegrationTestCase`` is
  deprecated, implement the new static method ``getFixturesDirectory()``
  instead, which will be abstract in 4.0.

* The data providers ``getTests()`` and ``getLegacyTests()`` on
  ``Twig\Test\IntegrationTestCase`` are considered final as of Twig 3.13.

Loaders
-------

* Overriding ``Twig\Loader\FilesystemLoader::addPath()`` or ``prependPath()``
  without declaring their ``bool $check = true`` third argument is deprecated as
  of Twig 3.31; the argument will be part of their signature in Twig 4.0.

Environment
-----------

* Cloning a ``Twig\Environment`` instance is deprecated as of Twig 3.30 and will
  throw in Twig 4.0. A clone keeps the templates and runtimes created by the
  original environment, and those resolve their globals, extensions, and charset
  against the environment that created them. Build a new environment instead.

* As of Twig 3.32, registering a global with an integer key triggers a
  deprecation, whether you call ``Twig\Environment::addGlobal()`` with a name
  like ``'42'`` or return an integer key from
  ``Twig\Extension\GlobalsInterface::getGlobals()``.

  Twig 3.x renumbers integer keys when merging globals. Twig 4.0 preserves
  those keys and keeps only one value per key.

  A Twig function with ``needs_context`` can observe both changes. For example,
  if an extension provides ``[42 => 'Pending']`` and you call
  ``$twig->addGlobal('42', 'Approved')``, the function receives both values at
  keys ``0`` and ``1`` in Twig 3.x. In Twig 4.0, it receives only ``'Approved'``
  at key ``42`` because the environment's value takes precedence.

  Use distinct descriptive names for values you need to keep separate. If you
  need integer keys, put them in an array under a named global. For example,
  replace ``$twig->addGlobal('42', 'Pending')`` with::

      $twig->addGlobal('status_labels', [42 => 'Pending']);

  Then use the key in your template:

  .. code-block:: twig

      {{ status_labels[42] }}

* The ``Twig\Environment::mergeGlobals()`` method is deprecated as of Twig 3.14
  and will be removed in Twig 4.0:

  Before::

      $context = $twig->mergeGlobals($context);

  After::

      $context += $twig->getGlobals();

Functions/Filters/Tests
-----------------------

* As of Twig 3.32, ``withDynamicArguments()`` deprecates passing a list of
  captures whose length differs from the number of wildcards in the pattern.
  Pass one entry in ``$arguments`` for each ``*`` in ``$dynamicName``, or an
  empty list for a fixed name.

* The ``deprecated``, ``deprecating_package``, ``alternative`` options on Twig
  functions/filters/Tests are deprecated as of Twig 3.15, and will be removed
  in Twig 4.0. Use the ``deprecation_info`` option instead:

  Before::

      $twig->addFunction(new TwigFunction('upper', 'upper', [
          'deprecated' => '3.12', 'deprecating_package' => 'twig/twig',
      ]));

  After::

      $twig->addFunction(new TwigFunction('upper', 'upper', [
          'deprecation_info' => new DeprecatedCallableInfo('twig/twig', '3.12'),
      ]));

* For variadic arguments, use snake-case for the argument name to ease the
  transition to 4.0.

* Passing a ``string`` or an ``array`` to Twig callable arguments accepting
  arrow functions is deprecated as of Twig 3.15; these arguments will have a
  ``\Closure`` type hint in 4.0.

* Returning ``null`` from ``TwigFilter::getSafe()`` and
  ``TwigFunction::getSafe()`` is deprecated as of Twig 3.16; return ``[]``
  instead.

Operators
---------

* An operator precedence must be part of the [0, 512] range as of Twig 3.21.

* The ``.`` operator allows accessing class constants as of Twig 3.15.
  This can be a BC break if you don't use UPPERCASE constant names.

* Using ``~`` in an expression with the ``+`` or ``-`` operators without using
  parentheses to clarify precedence triggers a deprecation as of Twig 3.15 (in
  Twig 4.0, ``+`` / ``-`` will have a higher precedence than ``~``).

  For example, the following expression will trigger a deprecation in Twig 3.15::

    {{ '42' ~ 1 + 41 }}

  To avoid the deprecation, wrap the concatenation in parentheses to clarify
  the precedence::

    {{ ('42' ~ 1) + 41 }} {# this is equivalent to what Twig 3.x does without the parentheses #}

    {# or #}

    {{ '42' ~ (1 + 41) }} {# this is equivalent to what Twig 4.x will do without the parentheses #}

* Using ``??`` without explicit parentheses to clarify precedence triggers a
  deprecation as of Twig 3.15 (in Twig 4.0, ``??`` will have the lowest
  precedence).

  For example, the following expression will trigger a deprecation in Twig 3.15::

    {{ 'notnull' ?? 'foo' ~ '_bar' }}

  To avoid the deprecation, wrap the ``??`` expression in parentheses to clarify
  the precedence::

    {{ ('notnull' ?? 'foo') ~ '_bar' }} {# this is equivalent to what Twig 3.x does without the parentheses #}

    {# or #}

    {{ 'notnull' ?? ('foo' ~ '_bar') }} {# this is equivalent to what Twig 4.x will do without the parentheses #}

* Using the ``not`` unary operator in an expression with ``*``, ``/``, ``//``,
  or ``%`` operators without explicit parentheses to clarify precedence
  triggers a deprecation as of Twig 3.15 (in Twig 4.0, ``not`` will have a
  higher precedence than ``*``, ``/``, ``//``, and ``%``).

  For example, the following expression will trigger a deprecation in Twig 3.15::

    {{ not 1 * 2 }}

  To avoid the deprecation, wrap the concatenation in parentheses to clarify
  the precedence::

    {{ (not 1 * 2) }} {# this is equivalent to what Twig 3.x does without the parentheses #}

    {# or #}

    {{ (not 1) * 2 }} {# this is equivalent to what Twig 4.x will do without the parentheses #}

* Using the ``|`` operator in an expression with ``+`` or ``-`` without explicit
  parentheses to clarify precedence triggers a deprecation as of Twig 3.21 (in
  Twig 4.0, ``|`` will have a higher precedence than ``+`` and ``-``).

  For example, the following expression will trigger a deprecation in Twig 3.21::

    {{ -1|abs }}

  To avoid the deprecation, add parentheses to clarify the precedence::

    {{ -(1|abs) }} {# this is equivalent to what Twig 3.x does without the parentheses #}

    {# or #}

    {{ (-1)|abs }} {# this is equivalent to what Twig 4.x will do without the parentheses #}

* The ``Twig\Extension\ExtensionInterface::getOperators()`` method is deprecated
  as of Twig 3.21, use ``Twig\Extension\ExtensionInterface::getExpressionParsers()``
  instead:

  Before::

      public function getOperators(): array {
          return [
              'not' => [
                  'precedence' => 10,
                  'class' => NotUnary::class,
              ],
          ];
      }

  After::

      public function getExpressionParsers(): array {
          return [
              new UnaryOperatorExpressionParser(NotUnary::class, 'not', 10),
          ];
      }

* The ``Twig\OperatorPrecedenceChange`` class is deprecated as of Twig 3.21,
  use ``Twig\ExpressionParser\PrecedenceChange`` instead.

* Not implementing the ``getOperatorTokens()`` method in
  ``Twig\ExpressionParser\ExpressionParserInterface`` implementations is
  deprecated as of Twig 3.24. This method will be added to the interface in
  Twig 4.0. It returns the operator token strings that the expression parser
  handles (used by the Lexer and the parser registry). If your custom
  expression parser extends ``Twig\ExpressionParser\AbstractExpressionParser``,
  the default implementation returns ``[$this->getName(), ...$this->getAliases()]``.
  Override it if your parser doesn't handle operator tokens (return ``[]``) or if
  the operator tokens differ from the parser name.
