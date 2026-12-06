<!--
id: testing
tags: ''
-->

# Testing

The module's tests run from a Drupal site that has the module installed and `aklump/drupal-phpunit-integration` in its test harness (for example `tests_phpunit/` beside the web root).

| Suite | Location | What it covers |
|---|---|---|
| Unit | `tests/src/Unit` | Pure classes: `Tags`, rules, helpers. |
| Integration | `tests/src/Integration` | Classes with mocked Drupal services. |
| Kernel | `tests/src/Kernel` | Storage, save and load against a real database: reconcile, conversion, attach on load, paragraphs, paragraph commands. |

Point the site harness's `phpunit.xml` at those three directories, then from the site root:

```shell
XDEBUG_MODE=off bin/run-phpunit-tests.sh --filter=field_tag
XDEBUG_MODE=off bin/run-phpunit-tests.sh --testsuite=kernel
```

Kernel tests need `SIMPLETEST_DB`. On a Lando site, the GOP runner builds it from `lando info` (the database's external port), so they run from the host. Run with `--flush` after moving or renaming test classes.

`phpunit.xml` forces `@covers`: list the class under test with `@covers`, everything else it runs with `@uses`.

## End-to-end

Browser specs drive the real edit form: reorder, add and remove, image uploads, paragraph commands. They live in the host site (GOP: `tests_playwright/tests/field-tag/`) because they need its content types. Each spec creates its own node through a fixture script and deletes it afterwards.

```shell
bin/run-playwright-tests.sh --project=editor
```
