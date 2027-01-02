# Working on Twig with a coding agent

Read `.agents/skills/pr-review/SKILL.md` before you review a pull request, and before you change any code, test or documentation. It explains how to check a change, whether it's yours or someone else's. This file adds the rules of this repository. They win when the two disagree.

`pr-review` is a copy from https://github.com/symfony/skills, so don't edit it here. Change a rule that applies to any project there. Every Monday, the `update-skills.yml` workflow opens a PR with the changes.

## Branches

- Bug fixes, features and deprecations target `3.x`. This branch is regularly merged into `4.x`.
- Only target `4.x` for removals, BC breaks, and changes to code that only exists on `4.x`.
- When the code is different on `4.x`, end the description with how to resolve the merge.

## What a change needs

- A bug fix, a feature and a deprecation need a line at the end of the first section of `CHANGELOG`. This file also covers the packages in `extra/`. Performance work, refactorings, tests and documentation don't need a line.
- Test the behavior of the template language with a `.test` file in `tests/Fixtures/`, or in the `Tests/Fixtures/` directory of an extra package. Test the PHP API with PHPUnit. When the code that a node compiles to changes, update its test in `tests/Node/`.
- Document a new tag, filter, function, test, operator or option in `doc/`, in the same pull request, with a `versionadded` directive. This also applies to the extra packages. A new page must be listed in the `index.rst` file of its directory. After a change to an operator, run `php bin/generate_operators_precedence.php`.
- A deprecation needs `trigger_deprecation()`, an entry in `doc/deprecated.rst` and a line in `CHANGELOG`.
- Read `doc/backward_compatibility.rst` before you change existing behavior. Compiled templates and the shape of the node tree can change in any release. The output of a template can only change to fix a bug or a security issue.

## Sandbox and escaping

- Anything that reads an attribute, calls a method, converts a value to a string or accepts a callable must respect the sandbox policy. Test it with a strict policy, like in `tests/Extension/SandboxTest.php`.
- Before you set the `always_allowed_in_sandbox` option, check the criteria in `doc/sandbox.rst`.
- Only declare a filter or a function safe with `is_safe` when its output is safe for every input.
- `.oss-scanner/threat_model.md` lists what must always hold. Check your change against it when it touches the compiler, the sandbox, the escaping or the loaders.
- Never describe a sandbox bypass or an escaping flaw in a public issue or pull request. Report it as explained in `.github/SECURITY.md`.

## Checks

```bash
composer install
vendor/bin/simple-phpunit
vendor/bin/simple-phpunit --filter SandboxTest
vendor/bin/php-cs-fixer fix
vendor/bin/phpstan
```

The CI also runs the tests with the `use_yield` option enabled. When your change touches compiled code, set `'use_yield' => true` in `src/Environment.php`, run the tests again, and don't commit this line.

On `4.x`, use `vendor/bin/phpunit` instead of `vendor/bin/simple-phpunit`, also for the extra packages. This branch doesn't have the `use_yield` option.

Each extra package has its own dependencies, and its tests need PHPUnit 11:

```bash
cd extra/string-extra
composer install
SYMFONY_PHPUNIT_VERSION=11.3 ../../vendor/bin/simple-phpunit
```

Composer installs the `4.x` branch of Twig there, so these tests don't use your changes to `src/`. `.oss-scanner/Dockerfile` shows how to use the local version with a path repository.

## Pull requests

- The title says what the change does, in the imperative and without a component prefix.
- The description ends up in the merge commit. Say what changes and why in a few sentences, with a template that shows the difference when there is one. Don't list the checks you ran.
- Don't mention issues or pull requests in the code or the tests.
