# AGENTS.md

Latte tags that print `<script>` and `<link rel="stylesheet">` with Subresource Integrity hashes, and optionally build one file from several resources. See `README.md` for what the library does and how it's configured.

## Code

- `src/SriConfig.php` resolves aliases to URLs and hashes, for local files in direct or build mode, and for remote resources
- `src/FileBuilder.php` writes the built files in build mode, named after a hash of their content
- `src/Bridges/Latte/` has the Latte extension, `Nodes/SriNodeFactory.php` parses the tag arguments, and the nodes print the tags
- `src/Bridges/Nette/Extension.php` is the Nette DI extension with the config schema

URLs and hashes are computed, and files built, when Latte compiles a template, not when it renders it. So everything they depend on must be in `SriConfig::getCacheKey()`, which `LatteExtension::getCacheKey()` returns, otherwise templates keep stale URLs and hashes.

Latte drops the quotes when it parses strings, but unquoted names are aliases and quoted strings are text, so `SriNodeFactory` finds the quoted strings in the tokens. `TokenStream::peek()` returns `?Token` in Latte 3.0 and `Token` in 3.1, use `getIndex()`, `seek()` and `consume()`, which are the same in both.

## Checks

`composer test` runs, in this order, and stops at the first failure:

- `composer lint`: PHP Parallel Lint
- `composer phpcs`: PHP_CodeSniffer with `spaze/coding-standard`, `composer cs-fix` fixes what it can
- `composer phpstan`: PHPStan at level `max` with bleeding edge, `src` and `tests` both
- `composer tester`: Nette Tester, also writes `coverage.html`, don't commit it

Indent with tabs, see `.editorconfig`.

Tests are `.phpt` files with `@testCase` classes. Their temp directories in `temp/tests/` are named after the runner's thread number, so run them with `composer tester` or `vendor/bin/tester -c tests/php-unix.ini tests/`. To see the result of each test method, run a single file with a thread number, from its directory like the runner does, because some tests use paths relative to it: `cd tests && NETTE_TESTER_THREAD=1 php -n -c php-unix.ini SriConfigTest.phpt`.

## CI

GitHub Actions runs `composer validate --strict`, then `composer test`, on PHP 8.4, 8.5 and 8.6, each with the newest and with `--prefer-lowest` dependencies. The lowest versions differ between PHP versions, and PHPStan results depend on their PHPDoc types, so check every PHP version you can. To reproduce a job, copy the project to a temporary directory, run `composer config platform.php 8.5.14` (or another version) and `composer update --prefer-lowest` there, and run the checks with the matching PHP binary.

## Commits

- One commit per bug or change, with its tests, and each commit passes `composer test` on its own
- Update `README.md` when behavior or configuration changes
- Commit messages: a subject line, then a body with one line per paragraph (don't wrap lines), and code like class names, attributes and config keys in Markdown backticks
- No `Co-Authored-By` trailers
