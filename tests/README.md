# Tests

```
php tests/run.php              everything, about 2 minutes
php tests/run.php --quick      what the commit hook runs
php tests/run.php --filter=api only the tests whose name contains "api"
php tests/run.php --keep       leave the test application on disk, with its logs
php tests/run.php --db=mysql   on another database: sqlite (default), grugletdb, mysql
```

PHP 8.3 or 8.4 with the curl, sqlite3 and pdo_sqlite extensions (mysqli and pdo_mysql
too for MySQL). No packages to install: there is no test library, `run.php` is all of it.

## What a run does

It creates `app/apptest<random>/` with a new database, two users (an
administrator and an ordinary one) and one worktable (`Rubrica`), starts a few
PHP built-in servers on free local ports and calls the application over HTTP, as
a browser or a script would. The folder is removed at the end. Installations and
their data are never touched.

Tests marked `adodb` run a second time with `CAMILA_API_DB_ADODB` on.

The application runs with `error_reporting(E_ALL)`, whatever `php.ini` says, and a test fails if PHP
reports a warning, a notice or a deprecation while it runs, even when the answer is still right.

A run shows the time the test application took to set up, and the time of each test of 5 seconds
or more.

## Other databases

* **GrugletDB** needs nothing: `--db=grugletdb`. The API goes through ADOdb, as in the packages,
  so the `adodb` tests do not run twice.
* **MySQL** needs an existing database, made for the tests, and its address in `CAMILA_TEST_DB_DSN`:

  ```
  CREATE DATABASE camila_test CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci;
  CAMILA_TEST_DB_DSN=mysqli://user:password@127.0.0.1/camila_test php tests/run.php --db=mysql
  ```

  The tables of a run have the name of its test application as prefix, and are dropped at the end
  (`--keep` leaves them). CI uses `utf8mb3`, which older installations have: there characters of
  4 bytes, most emoji among them, are saved as `[emoji]`. In `utf8mb4` they are saved as they are.

  Windows does not tell upper from lower case in table names, Linux does.

## Tests of a plugin

A plugin keeps its tests in its own repository, in `tests/cases/`, and they run with this runner:

```
php tests/run.php --plugin=../<plugin folder> --with=../<another plugin it needs>
```

Only the plugin's cases are run. The test application gets the plugins installed as
`cli.php init-plugin` does, those of `--with` first, and a page `cf_worktable<N>.php` for each sheet.
`$app->plugins` maps their names to their folders, and `$app->php($script, $args)` runs a script inside
the application (it loads the framework with `tests/lib/bootstrap.php`). The first example is
[segreteria-campo](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-segreteria-campo/tree/main/tests).

## At commit and at push

* Commit (optional, not enabled for now: only the full run is used):
  `git config core.hooksPath .githooks`, once per clone. The hook runs
  the `--quick` tests on the files as they are in the folder, staged or not.
  On Linux and macOS the hook must be executable: `git add --chmod=+x .githooks/pre-commit`.
* Push and pull request: `.github/workflows/tests.yml` runs everything on GitHub.

## Adding a test

In a file of `tests/cases/`:

```php
test('api: what must stay true', function (TestApp $app) {
    $response = $app->visitor()->api('GET', 'records/rubrica', null, 'token-admin1');
    same(200, $response->status, $response->body);
}, array('quick' => true, 'adodb' => true, 'flags' => array('CAMILA_LOGIN_AUDIT')));
```

Each test starts from the database as it was right after setup. `$app->sql()`
reads and writes it directly; `$app->tables()`, `$app->columns($table)` and `$app->indexes($table)`
describe it on every database. A test about one database only says so: `array('db' => array('sqlite'))`.
 `$app->login('admin1')` returns a logged-in
visitor; `$app->parallel()` sends API calls at the same moment.

A fixed bug deserves a test that fails without the fix.

## Not covered

PostgreSQL, separate authentication database
(`CAMILA_AUTH_DSN`), plugins (their tests are in their repositories), the JavaScript in the browser,
MCP and OAuth, imports, PDF content.

## Syntax check

Every PHP file is checked, except `camila/templates/`, whose files are code templates with placeholders.
