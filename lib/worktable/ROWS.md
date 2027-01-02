# Reading and writing rows

Design. Steps 1 to 4 are done: rows are read, not yet written. It gives the package the operations it needs to be used by itself: by a PHP
application without the Camila PHP Framework, by a version in Python and by tools for a language model.

## What writing does today

The records API of the framework (PHP-CRUD-API, `api.include.php`) does not look at the definition when it
writes. Tried on SQLite on 2027-01-01, each of these is answered 200:

| Definition says | What is stored |
|---|---|
| required | the row without the value |
| unique | the duplicate |
| list of options | any value |
| maximum length | the longer value |
| read only | the new value, on update |
| default, forced case | nothing is applied |
| automatic number | no number |
| integer | the text, as SQLite allows |
| date | what PHP makes of the text: `tomorrow` becomes a date |
| formula | nothing; the column is read empty, the classic pages compute it |
| (a column that does not exist) | it is ignored |

Two writers of one row do not notice each other: the last one wins. System columns sent by the client are
ignored, except the id, which makes the request fail with a 500. `tests/cases/writes.php` pins all of this.

## Scope

In: read one row, list and count, create (one or several, all or none), update, delete.

Out, and left to PHP-CRUD-API: joins, alternative (`OR`) filters, distinct values, increment, attachments,
geographic filters. Formulas and queries stay with the classic pages.

## Who is asking

Every operation works for an **actor**: user name, surname, name, group, kind of visibility, and whether the
user is an administrator. The application builds it from its own login, never from the arguments of a
request. There is no operation without one, so visibility and permissions cannot be forgotten.

## Operations

```php
$records = Records::open($catalogue, $visibility, $language, $worktableId, $actor, $uuid);  // or null

$records->get($id, $columns = null): ?array
$records->find(array $filters = [], ?string $order = null, int $page = 1, int $size = 20,
    $columns = null): array          // ['records' => [...], 'total' => n]
$records->create(array $values)      // the id
$records->createMany(array $rows)    // the ids, all or none
$records->update($id, array $values, ?int $version = null): bool
$records->delete($id): bool
```

- Columns are called as in the definition and in the records API.
- `$id` is the number of the row, or its uuid where the application uses them.
- System columns are not returned and cannot be written. A replica (`_replica=1` of the records API, for
  administrators) keeps the system columns and the id it is sent and moves the counter: `create` and
  `update` take that as an option.
- `create` answers with the number of the row, also where rows have a uuid. `delete` removes the row.
- A row the actor may not see is answered like a row that does not exist.
- `$version` is `mod_num` as it was read: an update of a row changed in the meantime is refused.
- Filters are those of the records API, `column,operator,value`, all of them true at once: `eq`, `neq`,
  `lt`, `le`, `gt`, `ge`, `cs`, `sw`, `ew`, `in`, `bt`, `is`, `nis`. Column names come only from the
  definition; values are given apart from the SQL, for the driver to bind or quote. `%` and `_` are searched for as they are written; the records API
  does not escape them for SQLite and GrugletDB, and finds nothing.
- `find` gives 20 rows, at most 1000; it refuses an unknown column also in the order, which the records API
  ignores. Both throw `InvalidQuery`.
- Reading needs no `Host`: `Records::open` takes what it uses. `can()` says what the actor may do.

## Applied at every operation

| Rule | From |
|---|---|
| Rows the actor reaches | `Visibility` and `Rows::visibility`, as the records API today |
| Group and "personal" columns of a new row, when not given | the actor, as the forms do |
| What the actor may do | `can create`, `can update`, `can delete` of the worktable; administrators may all |
| System columns, numbers, uuid | `Rows`, `Database::nextNumber` |

Permissions are read from the catalogue once per request, like the visibility columns.

## Checked at every write

The package checks by default. A caller can switch the checks off, and the records API does, so that what
works today keeps working.

| Definition | With checks on |
|---|---|
| unknown column | refused |
| required | refused if missing on create, or emptied on update |
| type | integer, number, date `YYYY-MM-DD`, date and time: anything else is refused |
| list of options | only a value of the list |
| maximum length | refused if longer |
| unique | refused if another row has the value |
| read only | refused on update, except for administrators, as in the forms |
| default, forced case | applied |
| automatic number | given by the package |
| lookup | the value must be in the other worktable |
| formula, query | cannot be written |

A user who is not an administrator cannot give a row a group other than their own.

A refusal names every column that is wrong and why (`InvalidRecord`); a duplicate and an old version are a
`Conflict`. "Unique" is looked up before writing: two writers at the same moment can both pass, until the
data table has an index for it.

`Rules` applies what needs only the definition and the values: `forCreate` and `forUpdate` answer the values
to write, or throw `InvalidRecord`. A default can be a word or an expression of the application (today, the
user's name): the application gives `Rules` the function that turns it into a value. Unique, lookup,
automatic numbers, lists taken from a query and the group come with `create` and `update` (step 5).

Types are those of `Types::fits`, which the update of a table uses too. Phone numbers and links are texts
here, while the classic forms also want digits only and `http://`.

## The framework

The records API keeps its routes, its parsing and its answers. Its writes (`createSingle`, `updateSingle`,
`deleteSingle`) call these operations with the checks off: the code moves, there are not two copies of it.
Reading stays in PHP-CRUD-API, which does more. The simple list therefore exists twice, until the framework
reads through the package too.

### Permissions

`Permissions::of` reads them from the catalogue, once per request, and the records API asks it in
`RecordService::worktableRights`: records, `permissions/{table}` and attachments. Administrators may do all,
others what the worktable allows, everyone reads; a setting that says nothing does not allow. The
`.access.inc.php` files are no longer generated nor read. One left by an earlier version is removed with its
worktable. A worktable that had no such file allowed everything, and now follows its settings.

### One connection, through ADOdb

The package talks to the database through ADOdb only, on the connection it is given: GrugletDB has a driver
for ADOdb and none for PDO, and the package has to work by itself on the three databases.
`Database::nextNumber` does not do that yet: it takes the `\PDO` of the records API and cannot be called
without one.

A batch is a transaction of one connection. So, to write through the package, the records API has to use the
same ADOdb connection: it runs on ADOdb always (today an option, see `camila/specs/api/adodb.md`, and on
GrugletDB already the only way) and hands the connection under its `CamilaApiAdodbPdo` to the package.
PHP-CRUD-API does not change: it keeps calling
a `PDO`, and `CamilaApiAdodbPdo` is one. On SQLite and MySQL that connection is ADOdb's `pdo` driver, whose
`databaseType` is `pdo`: the package has to tell the database apart from `dsnType` there. Today it does not,
and its numbering takes the wrong branch (`GenID` on a new SQLite database fails).
`nextNumber` then loses its `\PDO`. This changes how every request of the records API reaches SQLite and
MySQL, so it is a step of its own.

What the records API does to the values for the database (`camila_db_storable`, emoji on a MySQL server
that is not utf8mb4) stays in the framework, which hands them over already changed.

## Tools for a language model

The framework already answers an MCP client with eight tools over the records API. `describe_table` returns
the columns of the database, without options or "required", and the writes accept anything, as above. On the
package, `describe_table` returns the definition and the writes are checked: a model is told what is wrong
instead of storing it.

## Databases

SQLite, MySQL and GrugletDB. Whether `cs`, `sw` and `ew` distinguish capitals differs between them. Each
operator has to be tried on GrugletDB before it is promised.

## Steps

Each step ends with the whole suite on SQLite and GrugletDB.

| Step | Content |
|---|---|
| 1 | Tests that pin what the records API does today when it writes: `tests/cases/writes.php` (done) |
| 2 | The records API asks the package what the user may do; `.access.inc.php` is no longer generated (done) |
| 3 | The rules of the fields: definition and values in, errors out, no database (done) |
| 4 | `get` and `find`, with visibility and permissions (done) |
| 5 | `create`, `update`, `delete` |
| 6 | The records API runs on ADOdb only; `nextNumber` takes no `\PDO` |
| 7 | The records API writes through them, checks off |
| 8 | The MCP tools use the package, checks on |

## Decided on 2027-01-01

1. The records API writes through the package (step 7).
2. The checks are for whoever uses the package and for the MCP tools; the records API stays as it is.
3. The package fills the group and "personal" columns of a new row from the actor; the records API leaves
   them as they are sent.
4. The records API always runs on ADOdb, on every database (step 6).
5. The records API asks the package what the user may do, not the generated files (step 2).
