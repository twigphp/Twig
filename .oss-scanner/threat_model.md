# Threat model

This file steers the [OSS Scanner](https://github.com/anthropics/oss-scanner). Vulnerabilities found by other means are reported as the [security policy](../.github/SECURITY.md) describes, to security@symfony.com.

## What this project does

`twigphp/Twig` holds Twig, the template engine for PHP (`src`), and the extra packages split from `extra` (`splitsh.json`): `cache-extra`, `clock-extra`, `cssinliner-extra`, `html-extra`, `inky-extra`, `intl-extra`, `markdown-extra`, `string-extra` and `twig-extra-bundle`. Twig parses a template, compiles it to a PHP class, stores that class in its cache (`FilesystemCache`) and runs it to render.

The application is the code that renders templates with Twig: web pages, emails, text. Most applications only render templates written by their developers. Some let their users write templates, and render them in the sandbox.

## Where untrusted input enters

There are two attackers: the author of a sandboxed template, and anyone whose data reaches a template. Untrusted:

- The whole source of a sandboxed template: a template rendered through `Twig\Sandbox\Sandbox`, the `render_sandboxed()` function, or the deprecated `SandboxExtension` (enabled globally, by a `SourcePolicyInterface`, by the `sandbox` tag or by the `sandboxed` argument of `include()`). Template names, macro and block names, attribute names, string literals, numbers and every expression are chosen by its author.
- The values that the application passes to a render: strings printed with autoescaping or through `escape`, and the values given to filters, functions and tests (`nl2br`, `striptags`, `format`, `replace`, `split`, `url_encode`, `json_encode`, `date`, `data_uri`, `html_attr`, `html_classes`, `u`, `slug`, the `intl-extra` formatters, `inline_css`, `inky_to_html`, `html_to_markdown`).
- Template names built from a request and given to `render()`, `include()` or `source()` with `FilesystemLoader`.

What is trusted:

- Templates rendered without the sandbox: Twig treats their source as code, and the regular environment is not a security boundary.
- The application: the environment and its options, the loaders and their paths, the extensions, filters, functions, tests, globals and runtime loaders it registers, the security policy, the escaper strategies and safe classes it adds.
- The objects the application passes to a render: their methods and properties run as written. The sandbox only decides which of them a template may reach.
- The cache directory and the template directories.

## Security properties that must hold

- Compiling never turns template source into PHP code. Names, identifiers, strings and numbers reach the compiled class as escaped literals, whatever the tag or the expression.
- A sandboxed template uses only the tags, filters, functions and tests that the policy allows, and reaches only the methods and properties it allows, `__toString()` included, whatever the construct: attribute access, destructuring, spread arguments, mapping keys, operators, tests, filters that iterate or convert their input (`join`, `column`, `replace`), included, embedded and inherited templates.
- A sandboxed template never passes a callable other than a `Closure` to `sort`, `filter`, `map`, `reduce` or any other callback argument of Twig.
- The sandbox applies to a template whatever was compiled, cached or rendered before: a template compiled outside the sandbox is checked when it renders inside it, and the reverse.
- Autoescaping escapes every printed expression for the strategy of its context, unless `raw` is applied or each filter and function that produces it is declared safe for that strategy. No operator, variable name, macro, block or tag drops it. The `is_safe` declarations of Twig and its extras hold for every input.
- `escape` returns, for each built-in strategy (`html`, `js`, `css`, `url`, `html_attr`, `html_attr_relaxed`) and any input, a string that stays in its context.
- `FilesystemLoader` loads only files under its configured paths, whatever the name: dot segments, namespaces (`@name/../file`), absolute paths, null bytes.
- The name of a template never chooses the path of a cache file.

## Components that matter most

- The compiler: `Lexer`, `Parser`, `ExpressionParser` and its infix and prefix parsers, `Compiler`, the `compile()` methods of `src/Node`, `ModuleNode`.
- The sandbox: `src/Sandbox` (`Sandbox`, `SecurityPolicy`, `SecurityChecker`), `SandboxExtension`, `SandboxNodeVisitor`, `CheckSecurityNode`, `CheckSecurityCallNode`, `CheckToStringNode`, `CoercesChildrenToStringInterface`, `CoreExtension::getAttribute()`, `SandboxBridgeExtension` and `SandboxBridgeRuntime` (`render_sandboxed()`).
- Escaping: `EscaperExtension`, `EscaperRuntime`, `EscaperNodeVisitor`, `SafeAnalysisNodeVisitor`, `Markup`, the `autoescape` tag, `FileExtensionEscapingStrategy`, the `is_safe` and `pre_escape` options.
- `CoreExtension`: its filters, functions and tests, above all those that take callbacks, templates or objects (`include`, `source`, `attribute`, `block`, `constant`, `column`, `join`, `sort`, `map`, `filter`, `reduce`).
- Loading: `FilesystemLoader`, `ChainLoader`, `ArrayLoader`, `Environment::load()`, the names of the compiled classes, `FilesystemCache`.
- The extras whose output is declared safe: `html_attr` of `html-extra`, `markdown-extra`, `cssinliner-extra`, `inky-extra`.

Less important but in scope: the other functions and filters of `html-extra`, `intl-extra`, `string-extra`, `cache-extra`, `clock-extra`, `twig-extra-bundle`, `DebugExtension`, the profiler and its dumpers, `BlockChain`. Deprecated code paths are in scope as long as they ship.

## How to exercise it

The image has PHP 8.5 with `intl`, the dependencies of the root `composer.json` in `vendor`, and PHPUnit installed by `simple-phpunit`, as the CI runs it. Each extra package has its own `vendor`, where `twig/twig` links to the `src` directory of the repository, and runs its tests with `phpunit` (PHPUnit 11.3):

    vendor/bin/simple-phpunit --exclude-group not-root
    vendor/bin/simple-phpunit --filter SandboxTest
    cd extra/html-extra && phpunit

- `tests/IntegrationTest.php` runs the `.test` files of `tests/Fixtures`: templates, data, configuration and the expected output or exception, in `--TEMPLATE--`, `--DATA--`, `--CONFIG--`, `--EXPECT--` and `--EXCEPTION--` sections. A reproducer for escaping or compilation goes there.
- `tests/Sandbox/SandboxTest.php` tests the `Sandbox` class, `tests/Extension/SandboxTest.php` the policies, methods, properties and `__toString()`, `tests/Extension/SandboxStateChangeTest.php` and `tests/Extension/SandboxBridgeExtensionTest.php` the rest. A sandbox reproducer goes in one of them, with a strict `SecurityPolicy`.
- `tests/Extension/EscaperTest.php` tests the strategies, `tests/Loader/FilesystemTest.php` the template names.
- The scan runs as root, and root bypasses file permissions: the `not-root` group holds the tests that expect a permission to be denied.

## How we rate severity

- Critical: PHP code execution from the source of a template, including a sandboxed template under an empty policy.
- High: a sandboxed template that calls a PHP function or a method that the policy denies, or calls `__toString()` through many constructs; reading a file outside the paths of `FilesystemLoader`.
- Medium: a sandboxed template that reads a property or calls `__toString()` that the policy denies through one common construct; the policy skipped for some templates or some renders; autoescaping dropped by a common construct.
- Low: a sandbox bypass that needs an unusual policy, a custom test, a rare construct, an extra package or a deprecated API; autoescaping dropped in a narrow case; an `is_safe` declaration wider than the output allows; memory that grows without bound across renders with template arguments; XSS in the profiler.

For calibration, the published advisories were rated as follows:

- GHSA-45vw-wh46-2vx8, `_self.('...')` concatenated a string into a macro name compiled raw into PHP: critical.
- GHSA-7p85-w9px-jpjp, a single quote in the template name of `{% use %}` ended a PHP string in the compiled class: critical.
- GHSA-2q52-x2ff-qgfr, under a `SourcePolicyInterface`, `sort`, `filter`, `map` and `reduce` accepted callables other than closures: high.
- GHSA-mm6w-gr99-p3jj, object destructuring read properties and called methods without the policy: high.
- GHSA-pr2w-4gpj-cpq4, ternaries, comparisons, tests, `do` and ranges called `__toString()` without the policy: high.
- GHSA-52m2-vc4m-jj33, `@name/../file` read files outside the paths of `FilesystemLoader`: high.
- GHSA-7fxw-r6jv-74c8, `{% sandbox %}{% include %}` skipped the checks of cached templates: medium.
- GHSA-529h-vh3j-85hq, a cached template kept the sandbox state of its first render: medium.
- GHSA-vcc8-phrv-43wj, the `column` filter read properties without the policy: medium.
- GHSA-567w-cx2v-jc85, the `is true` test called `__toString()` without the policy: medium.
- GHSA-3xg3-cgvq-2xwr, the `??` operator dropped autoescaping: medium.
- GHSA-rc9g-xwx4-rmfh, the input of custom tests called `__toString()` without the policy: low.
- GHSA-qr49-4294-4gmw, the branch of a `guard` tag that is not selected skipped the tag allow-list: low.
- GHSA-63v2-9rx5-wjgr, a variable named like a macro import alias of another scope was not autoescaped: low.
- GHSA-jv8m-2544-3pg3, filters of the extras were declared `is_safe => ['all']`: low.
- GHSA-35wc-cvqg-78fp, `intl-extra` kept a formatter for each set of template arguments, without bound: low.
- GHSA-2g2g-8p8h-fgwm, the `HtmlDumper` of the profiler did not escape template names: low.

## Anything to leave alone

- Templates rendered without the sandbox. A finding that needs to write a template is in scope only when the template is sandboxed and its policy does not allow what the finding does.
- What the [sandbox documentation](../doc/sandbox.rst) lists as its limits: data visible through `_context` and arrays, error messages that name classes, variables and filters, allowed operations that use their arguments freely (iteration, `jsonSerialize()`, `offsetGet()`), objects that change between two iterations, the application's own filters, functions and extensions, the text of the template, and the CPU, memory and time a template consumes (GHSA-923g-j88x-j34q).
- What a policy that is not strict allows implicitly (the `extends` and `use` tags, the `parent`, `block` and `attribute` functions, every test), and what the documentation forbids: allowing `template_from_string()`, the `cache` tag or magic methods (`__call`, `__get`, `__set`), allowing `source()` when the loader paths hold files that template authors must not read, application filters that accept a `callable` or an untyped argument.
- What the documentation leaves to the application: `raw`, `markdown_to_html` on untrusted Markdown with a converter that lets HTML through, the `style` entries of `html_attr()`, `render_sandboxed()` declared safe for `html`, `BlockChain` with untrusted templates, reading a template inside the loader paths by a name the client chose.
- Preconditions that are already a compromise: writing to the cache directory or to the template directories, controlling the environment options, the policy or the extensions.
- Bugs in the dependencies (the Symfony components, `league/commonmark`, `erusev/parsedown`, `michelf/php-markdown`, `tempest/markdown`, `league/html-to-markdown`, `tijsverkoyen/css-to-inline-styles`, `lorenzo/pinky`, PHP and its extensions): they are separate projects. The way Twig uses them is in scope.
- `tests`, the `Tests` directories of the extras, `doc`, `bin` and `.github`.

## Reports

Include a reproducer written as a `.test` file in `tests/Fixtures` or as a PHPUnit test next to the affected class, the environment options and the policy it needs, and a patch against the scanned branch. The security team ports the fix to the maintained branches.
