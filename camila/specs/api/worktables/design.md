# API — Worktable management

**Status:** design agreed (2026-12-24, see [Decisions](#decisions)) and implemented (2026-12-30,
`tests/cases/worktables_api.php`).

## Goal

Everything an administrator does today on the classic worktable pages (`cf_worktable_admin.php`,
`cf_worktable_wizard*.php`, `cf_worktable_admin_cat.php`) can be done through `cf_api.php`, so that a
single page application can manage worktables.

Out of scope: rows ([records](../records/design.md)), attachments
([attachments](../attachments/design.md)) and loading rows into an existing worktable
([import](../worktable-import/design.md)), which already have their API.

## Model

A worktable is made of:

| Part | Where | Notes |
|---|---|---|
| Definition | `camila_worktables` | title, description, category, sequence, visibility filter, default order, insert/update/delete switches |
| Columns | `camila_worktables_cols` | one row per column, with all its properties |
| Data table | `<prefix>_worktable<id>` | exists only after the definition has been **applied** |
| Pages | `camila_pages`, `camila_pages_lang` | pre-created rows for `cf_worktable1.php` … `cf_worktable99.php` |
| Generated scripts | `var/worktables/*.inc.php` | used by the classic pages, rewritten on apply |

Changes to the definition are a **draft** until applied:

| Change | Effective |
|---|---|
| Title, column label | at once for the API: they are its table and column names |
| Removing a column | hidden by the API at once |
| Other column properties | reported by `GET /columns` when its cache expires, or at once after a change made by this API |
| New column, database type change | in the database only after apply |
| Any change | on the classic pages only after apply, which rewrites their scripts |

## General rules

- **Administrators only**, on every endpoint (`CamilaAuth::isAdmin()`), others get `403`. Session
  cookie or `X-API-Key`, as for the other core endpoints.
- Endpoints are core handlers in `camila/api/cf_handlers.inc.php`.
- Worktables and columns are identified by their **numeric id**, which does not change on rename.
- Errors answer `{ "message": "…" }`: `400` invalid input, `404` unknown id, `409` conflict with the
  current state, `500` database error. A failed request changes nothing where the database allows it.
- After a change to the structure or to a name, the handler clears the records API schema cache
  (kept for 10 seconds today), so the next request sees the new structure.
- A worktable takes **one change at a time**: settings, columns, apply, empty or delete sent while
  another of these runs on it gets `409`, without waiting. Apply, rebuild and delete from the classic
  pages are refused in the same way; their column editor does not take the lock. The lock is a file,
  `<table>.lock` among the generated scripts: it does not protect servers that do not share that folder.
- Records are not locked. On SQLite and GrugletDB only a change of database type writes the table
  again: a write that arrives meanwhile can get `500`, and on SQLite one that lands between the copy of
  the rows and the new table would be lost. GrugletDB brings the rows back a block at a time, so the
  sheet shows only part of them until it has finished.

## Endpoints

| Method and path | Classic page equivalent |
|---|---|
| `GET /worktables` | list of worktables |
| `GET /worktables/{id}` | column configuration |
| `POST /worktables` | wizard |
| `PATCH /worktables/{id}` | edit title, category, options |
| `DELETE /worktables/{id}` | Delete |
| `POST /worktables/{id}/columns` | add column |
| `PATCH /worktables/{id}/columns/{columnId}` | edit column |
| `DELETE /worktables/{id}/columns/{columnId}` | delete column |
| `POST /worktables/{id}/apply` | wizard step 3 |
| `POST /worktables/{id}/empty` | Rebuild |
| `GET /worktable-field-types` | type list of the column form |
| `GET /worktable-categories` | categories |
| `PATCH /worktable-categories/{number}` | rename a category |

### GET /worktables

All worktables, those never applied included, ordered by `sequence`.

```json
{ "worktables": [ {
  "id": 3, "name": "materiali", "label": "Materiali", "description": "Magazzino",
  "category": 2, "sequence": 3, "visibilityFilter": "",
  "order": { "column": 41, "direction": "asc" },
  "can": { "create": true, "update": true, "delete": true },
  "exists": true, "pending": false
} ] }
```

- `id` identifies the worktable here; `name` is the one of the records API, and `name` and `label` mean
  what they mean in `GET /columns`.
- `category`: the category the menu shows it under, `null` for none. It is read from the menu entry of
  the worktable: an import writes it there, not in the settings of the worktable.
- Not in the definition: the bookmarks an imported spreadsheet can carry.
- `order`: `null` when no column is chosen.
- `can`: the settings of the worktable. What the current user may do is `GET /permissions/{table}`.
- `exists`: the data table has been created.
- `pending`: never applied, or with columns added, changed or removed since the last apply, here or on
  the classic pages. In `camila_worktables_cols`, `applied_to_database` is `n` for a column never
  applied, `y` for an applied one, `c` for one changed or removed after that.

Not repeated here: the number of rows is in `GET /tables?metadata=1&count=1`.

### GET /worktables/{id}

The object above plus `columns`: the definition as it is, ordered by `sequence`, removed columns
excluded and those not applied included. `404` when there is no worktable with that id.

```json
{ "id": 41, "name": "tipologia", "label": "Tipologia", "abbrev": "Tipo", "sequence": 1,
  "type": "string-listofvalues", "options": ["Tende", "Brande"], "size": 30, "maxlength": 255,
  "required": false, "readonly": false, "visible": true, "unique": false,
  "default": "", "forceCase": "no", "fieldOptions": "", "help": "",
  "autosuggest": { "worktable": "", "column": "" }, "applied": true }
```

This is the editor's view. `GET /columns/{table}` stays the view of who uses the table: applied columns
only, cached for a few minutes, without the editor properties. The properties both give have the same
names and are built by the same code (`CamilaWorkTable::columnEntry`); here they are all present, empty
or `null` when not set.

### POST /worktables

Two forms, both answering `201` with the object of `GET /worktables/{id}`.

JSON, to create from a list of columns:

```json
{ "label": "Materiali", "description": "Magazzino", "category": 2,
  "columns": [ { "label": "Tipologia", "type": "string" } ], "apply": true }
```

Multipart, to create from a spreadsheet: `file` (`.xlsx`, `.xls`), `sheet` (zero based), `label`,
`description`, `apply`. The first row gives the column names; a configuration sheet after it is
honoured, as in the plugin definitions. It creates the columns only: rows are loaded with
`POST /tables/{name}/import`.

- `apply` defaults to `true`. With `false` the worktable is a draft, and `columns` may be left out.
- `label` and `description` are at most 50 characters, here and in `PATCH`.
- A label already answering to the same API name gets a number (`Materiali 2`), as the classic pages do.
- `409` when the next id would be above 99: sheet pages exist up to `cf_worktable99.php`.
- Each column follows the rules of [Columns](#columns). Everything is checked before anything is
  written; a creation that fails later removes what it had made.

From a spreadsheet:

- `label` and `description` are those sent, else those of the configuration sheet; a `label` is
  needed. `apply` is `true` or `false`.
- The configuration sheet gives columns, default order, permissions, visibility filter and bookmarks,
  as at installation. Its category is used when one of that name exists: unlike an installation, no
  category is renamed to make it.
- Column names are checked as above. Two columns of the same name are accepted with a configuration
  sheet, as the installation accepts them (the records API serves one of the two), and refused
  without it.

### PATCH /worktables/{id}

Any of `label`, `description`, `category` (number, or `null`), `sequence` (1 to 999),
`visibilityFilter`, `order` (`null` for none, `direction` defaults to `asc`), `can` (only the actions
given change). No data table change. Answers the object of `GET /worktables/{id}`.

- Everything is checked before anything is written: `400` for an unknown property or a bad value.
- `409` when `order` names a column not applied yet.
- The menu is written in the current language only, as the classic pages do.
- `label`, `description`, `order` and `can` rewrite the generated scripts of the worktable, from the
  applied columns only: that is where the records API reads permissions.

A new `label` changes the API name, so records URLs, formulas and plugins that use the old one stop
finding the table. The answer carries `previousName` when it changes.

### DELETE /worktables/{id}

**Deletes the data table and every row in it.** No confirmation parameter: asking the user is up to the
client.

Removes the definition, **all** its column rows (removed columns included), its bookmarks, the copy a
failed update may have left and the generated scripts; its page goes back to what the installation
puts there, and a category left empty is hidden. Answers `{ "status": "ok", "id": 3 }`. The classic
pages delete in the same way. Files attached to the rows stay where they are.

### Columns

`POST` takes the properties of the column object above except `id` and `applied`; only `label` is
required, `type` defaults to `string`, `abbrev` to the label and `sequence` to the last. It answers
`201` with the column object. `PATCH` takes any of them and answers `200` with the column. `POST`,
`PATCH` and `DELETE` mark the worktable `pending`; `404` for a worktable or column that is not there.

- `400` for an unknown property or a bad value.
- A `lookup` needs `fieldOptions` `"Worktable(Column)"`, naming an existing worktable and column.
- `label` and `abbrev` cannot contain `,` `=` `#` or a backslash, which separate names in the mappings.
- `label` is at most 40 characters. `409` when its API name is already used by another column of the
  worktable, or is that of a system column (`id`, `uuid`, `created`, …).
- `options` is stored as a comma separated list with no escape: a value with a comma is refused.
- A new `label` changes the API name of the column, with the same effects as for a worktable; the
  answer carries `previousName`.
- A `type` change that changes the database type (table below) is accepted only when every value
  already in the column can be converted, see [Type changes](#type-changes).

`DELETE` removes the column from the definition and answers `{ "status": "ok", "id": 41 }`. Its values
stay in the data table and are not served. When it was the `order` column, the worktable has none.

| Types | Database type |
|---|---|
| `integer`, `integer-listofvalues`, `autoincrement` | integer |
| `float` | double |
| `date` | date |
| `datetime` | timestamp |
| `textarea`, `html-textarea` | long text |
| `string`, `string-listofvalues`, `phonenumber`, `hyperlink`, `formula`, `query`, `lookup` | text, 250 |

`GET /worktable-field-types` returns this list with the translated labels, the database types named as
`dbType` in `GET /columns`:

```json
{ "types": [ { "type": "float", "label": "Decimal Number", "dbType": "double" } ] }
```

### Type changes

When the database type changes, every value of the column must fit the new one. Empty values always
do, and are stored as `NULL` in the types that are not text.

| New database type | Accepted values |
|---|---|
| integer | whole numbers, with an optional sign, in the 32 bit range |
| double | numbers with `.` as decimal separator |
| date | `YYYY-MM-DD`, an existing date |
| timestamp | `YYYY-MM-DD HH:MM:SS` |
| long text | any |
| text, 250 | at most 250 characters |

Otherwise the answer is `409` and nothing changes. There is no way to force it:

```json
{ "message": "3 rows have values that cannot be converted", "column": 41, "invalidRows": 3 }
```

The check runs on `PATCH` and again on apply, because rows can be written in between: the column keeps
its old database type until then. Apply checks for the classic pages too, which before converted
nothing and now stop with a message.

### POST /worktables/{id}/apply

Creates or updates the data table, keeping the rows, and rewrites the generated scripts. It answers the
object of `GET /worktables/{id}` and can be repeated when nothing is pending. The first apply also puts
the worktable in the menu, with insert, update and delete allowed unless set otherwise.

- `409` when the worktable has no columns, when a value cannot be converted, or when an earlier update
  left rows in the temporary table (SQLite).
- The scripts of the other worktables are rewritten too, since they may look this one up: only of those
  that have a table, from their applied columns.

SQLite and GrugletDB cannot change the type of a column. New columns are added with `ALTER TABLE`,
and the rows stay where they are. The table is written again only when a database type changes, or when
it lacks a column of the system (a table made by an older version): the rows are set aside, and the
table is recreated and filled again, not in one transaction, so on SQLite rows written meanwhile can be
lost. SQLite copies the table. GrugletDB, which stops a `SELECT` at 32 MiB, renames it and copies the
rows back in blocks of 500; if that fails halfway the rows are still in `temp_<table>`, and apply is
refused until they are recovered.

A column added this way is the last one of the table, wherever the sheet puts it: `GET /columns/{table}`
lists the columns in the order of the definition.

### POST /worktables/{id}/empty

**Deletes every row** and recreates the data table from the definition, pending changes included. No
confirmation parameter, as for `DELETE`. The classic pages call it *Rebuild*. Answers the object of
`GET /worktables/{id}`; `409` for a worktable never applied. A copy left by a failed update is not
touched.

### Categories

There are nine, pre-created as pages `cf_app.php?cat1` … `cat9`: they can be renamed
(`label`, `description`, in the current language), not added or deleted. Both are at most 50
characters; a `label` cannot contain a comma (`400`), since the classic page lists the categories
separated by commas, nor be that of another category (`409`). A category shows in the menu
only while a worktable uses it.

```json
{ "categories": [ { "number": 1, "label": "Categoria 1", "description": "CATEGORIA 1" } ] }
```

## Implementation

The logic is in `camila/datagrid/configurator.class.php`, together with the HTML of the pages: it
reads `$_REQUEST`, draws forms and ends the request with `camila_error_page()`.

**No duplicated logic:** each operation is written once, and the classic pages and the API call the
same code.

As `importXlsData` already does, each operation becomes a method of `configurator` that takes its
input as arguments, returns its result, draws nothing, reads no request global and reports errors with
exceptions. No second class.

- The code is **moved**, not copied: the change that adds a method also makes the page call it.
- The page keeps its form, and turns an exception into `camila_error_page()`.
- Before a piece is moved, a test covers what the classic page does with it.
- The API reads through what exists (`CamilaWorkTable`, the column configuration used by describe).
- The handlers only check the user, read the input and call the method. They clear the schema cache
  with `camila_api_cache_handle()`.
- Data goes through the framework's ADOdb connection, not through the PDO of php-crud-api, which
  cannot open GrugletDB.

Creating from a spreadsheet already runs without pages (`camila/db/import.inc.php`, used when
installing plugins).

Suggested order, each step usable and tested on its own:

1. `GET` endpoints. Done.
2. `PATCH` of worktables and categories (no change of structure). Done.
3. Columns and apply. Done.
4. Create, delete, empty. Done.

## Defects of the current code

To fix before the API exposes these operations.

Fixed (2026-12-29, `tests/cases/worktables.php`): deleting a worktable left the rows of its removed
columns in `camila_worktables_cols`, and the next worktable with the same id (`max(id) + 1`) inherited
them. Deletion now removes all the column rows; creation also removes those already left with the new
id by older versions.

Fixed (2026-12-30): a category left without worktables stayed in the menu after the administration page
moved the last one out of it; an apostrophe in the title of a worktable broke its generated script;
applying a worktable showed in the menu the ones never applied.

Fixed (2026-12-30): deleting a worktable kept its bookmarks, its place in the menu and its generated
scripts, which a later worktable with the same id took over; a spreadsheet column named `ID` or `UUID`
gave the table two columns of that name.

Fixed (2026-12-30): two updates of a worktable sent together took each other's copy of the rows, and
every later update was refused.

Fixed (2026-12-30): on GrugletDB a sheet over 32 MiB could not change its columns; on SQLite and
GrugletDB every apply copied the whole table, also for a new label.

## To check while implementing

- Two creations at the same time get the same id: the second fails on the primary key (`500`).
- On GrugletDB every statement that changes rows costs in proportion to the table. On 100,000 short
  rows, with PHP limited to 256 MB: adding a column took 11 s, changing a type 3.5 minutes and about
  260 MB of disk, emptying 1 minute. Empty and delete remove the rows in blocks of 2000 before dropping
  the table, which would otherwise run out of memory.
- `applied_to_database` must not go back to `n` once applied: with every column at `n`, apply takes the
  table for a new one and recreates it without its rows.

## Decisions

Taken on 2026-12-24.

| Question | Decision |
|---|---|
| Renaming a worktable or column that others refer to | allowed; the answer reports the old API name |
| Columns to edit (2026-12-29) | complete in `GET /worktables/{id}`; `GET /columns` unchanged |
| Type change that changes the database type | allowed when all the values can be converted; no forcing |
| Ids above 99 | refused; ids are still given as `max(id) + 1` |
| Confirmation of delete and empty | none in the API; the client asks the user |
