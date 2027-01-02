# CRUD API through ADOdb

The API reaches the application database through ADOdb, on every database. Frameworks before 2027-01-02
did so only with `CAMILA_API_DB_ADODB` set to `true`, and through PDO otherwise; the constant is no longer
read.

## Why

GrugletDB has a driver for ADOdb and none for PDO, and `lib/worktable`, which the API writes the rows of
the worktables with, talks to the database through ADOdb only, on the connection of the API.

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
  declares that SQLite and MySQL have no transactions, and its `BeginTrans()` then does nothing.
- **Database errors reach the API as `PDOException`**, so duplicate keys and constraint violations
  keep their API error codes.

The PDO extension is still required. `cf_api_controller.inc.php` treats `grugletdb` like SQLite.

## Tested

The tests of the framework go through it on SQLite and GrugletDB, and on MySQL in CI. PostgreSQL is not
tested.

## Ids of new worktable records

On SQLite the id is taken on the API's own connection (`GenericDB::camilaCounter`), in a savepoint,
writing before reading: inside a batch transaction any other connection finds the database locked. Other
databases use `GenID()` on the application's connection. A rolled back batch gives its numbers back on
SQLite; a refused single create still uses one.

## Parallel writes on SQLite

ADOdb opens SQLite without any wait, so a request failed at once while another one was writing.
`database.inc.php` and the two connections in `auth.class.inc.php` wait up to 10 seconds
(`busyTimeout`). PDO connections already wait (60 seconds by default).
