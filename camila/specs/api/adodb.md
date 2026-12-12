# CRUD API through ADOdb

Optional. Off by default: without the constant the API uses PDO exactly as before.

```php
define('CAMILA_API_DB_ADODB', true);   // in the application's var/<host>.inc.php
```

## Why

To run the API on databases PDO cannot open, such as GrugletDB, which has its own ADOdb driver.

## How it works

`api_adodb.inc.php` provides `CamilaApiAdodbPdo` and `CamilaApiAdodbStatement`, which offer the
part of `PDO` / `PDOStatement` that php-crud-api uses. Every statement goes through
`ADOConnection::Execute($sql, $parameters)`. Only the application database uses it: the two
connections for external authentication (`CAMILA_AUTH_DSN`) stay on PDO.

| Application database | ADOdb connection used by the API |
|---|---|
| `grugletdb` | the application's own connection |
| SQLite, MySQL, PostgreSQL | a new ADOdb `pdo` connection on the DSN the API builds |

The application keeps its own driver (`sqlite3`, `mysqli`, ...).

Rules that must hold:

- **Parameters are always bound.** A driver whose `_bindInputArray` is off is refused, because
  ADOdb would paste the values into the SQL text. The native `sqlite3` driver cannot bind at all.
- **Transactions on `pdo` connections are started on the PDO object.** ADOdb's `pdo` driver
  declares that MySQL has no transactions, and its `BeginTrans()` then silently does nothing.
- **Database errors reach the API as `PDOException`**, so duplicate keys and constraint violations
  keep their API error codes.

The PDO extension is still required.

## GrugletDB

`cf_api_controller.inc.php` treats `grugletdb` like SQLite. Still missing:

- **GrugletDB returns quoted aliases in lower case** (`SELECT 1 AS "TABLE_NAME"` gives
  `table_name`). The API reads the table structure through upper case aliases, so it finds no
  tables. SQLite keeps the spelling; GrugletDB has to do the same.
- The application does not register the GrugletDB ADOdb driver (`drivers/adodb/register.php`)
  before `database.inc.php` opens `CAMILA_DB_DSN`, so Camila as a whole does not run on it yet.

## Tested (2026-12-12)

- SQLite, the same requests with and without the constant: describe, OpenAPI, table list, list /
  filter / order / page / distinct, create, update, delete, duplicate key, batch with rollback and
  commit. Same answers, UUIDs and timestamps aside.
- GrugletDB (temporary database, a copy of GrugletDB patched only for the alias spelling): the
  same kinds of requests, including batch create.
- Not tested: MySQL, PostgreSQL, the `/columns` write routes.

## Ids of new worktable records

Independent of this option. On SQLite the id is taken on the API's own connection
(`GenericDB::camilaNextWorktableId`), in a savepoint, writing before reading. `GenID()` on the
application's connection returned `false` inside a batch transaction ("database is locked"), so a
`POST` of two or more records failed. Other databases still use `GenID()`. A rolled back batch
gives its numbers back; a refused single create still uses one, as before.

Tested with and without the constant: batch create, rollback, 8 parallel batches, missing sequence
table.

## Parallel writes on SQLite

ADOdb opens SQLite without any wait, so a request failed at once while another one was writing.
`database.inc.php` and the two connections in `auth.class.inc.php` now wait up to 10 seconds
(`busyTimeout`). PDO connections already wait (60 seconds by default).

64 parallel single creates, failed requests: 16-20 originally, 1-3 with the new ids, 0 with the
wait (tested with and without the constant).
