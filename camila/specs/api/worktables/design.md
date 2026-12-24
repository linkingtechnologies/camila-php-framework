# API — Worktable management

**Status:** design agreed (2026-12-24, see [Decisions](#decisions)). Nothing described under
[Endpoints](#endpoints) exists yet.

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
| New column, type change | in the database only after apply |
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

All worktables, drafts included, ordered by `sequence`.

```json
{ "worktables": [ {
  "id": 3, "title": "Materiali", "apiName": "materiali", "description": "Magazzino",
  "category": 2, "sequence": 3, "visibilityFilter": "",
  "order": { "column": 41, "direction": "asc" },
  "can": { "create": true, "update": true, "delete": true },
  "exists": true, "pending": false, "records": 128
} ] }
```

- `exists`: the data table has been created.
- `pending`: the definition has changes not applied yet.
- `records`: `null` while `exists` is `false`.

`GET /tables` is unchanged: it lists the tables a user can read, not their configuration.

### GET /worktables/{id}

The object above plus `columns`, ordered by `sequence`, removed columns excluded:

```json
{ "id": 41, "name": "Tipologia", "apiName": "tipologia", "abbrev": "Tipo", "sequence": 1,
  "type": "string-listofvalues", "options": ["Tende", "Brande"], "size": 30, "maxlength": 255,
  "required": false, "readonly": false, "visible": true, "unique": false,
  "default": "", "forceCase": "no", "fieldOptions": "", "help": "",
  "autosuggest": { "worktable": "", "column": "" }, "applied": true }
```

This is the editor's view. `GET /columns/{table}` stays the view of who uses the table: applied
columns only, without the editor properties.

### POST /worktables

Two forms, both answering `201` with the object of `GET /worktables/{id}`.

JSON, to create from a list of columns:

```json
{ "title": "Materiali", "description": "Magazzino", "category": 2,
  "columns": [ { "name": "Tipologia", "type": "string" } ], "apply": true }
```

Multipart, to create from a spreadsheet: `file` (`.xlsx`, `.xls`), `sheet` (zero based), `title`,
`description`, `apply`. The first row gives the column names; a configuration sheet after it is
honoured, as in the plugin definitions. It creates the columns only: rows are loaded with
`POST /tables/{name}/import`.

- `apply` defaults to `true`.
- `title` and `description` are at most 50 characters, here and in `PATCH`.
- A title already answering to the same API name gets a number (`Materiali 2`), as the classic pages do.
- `409` when the next id would be above 99: sheet pages exist up to `cf_worktable99.php`.

### PATCH /worktables/{id}

Any of `title`, `description`, `category` (number, or `null`), `sequence`, `visibilityFilter`, `order`,
`can`. No data table change.

A new `title` changes the API name, so records URLs, formulas and plugins that use the old one stop
finding the table. The answer carries `previousApiName` when it changes.

### DELETE /worktables/{id}

**Deletes the data table and every row in it.** No confirmation parameter: asking the user is up to the
client.

Removes the definition, **all** its column rows (removed columns included) and its bookmarks, hides
its page and deletes its generated scripts.

### Columns

`POST` takes the properties of the column object above; only `name` is required, `type` defaults to
`string`. `PATCH` takes any of them. Both mark the worktable `pending`.

- `name` is at most 40 characters. `409` when its API name is already used by another column of the
  worktable, or is that of a system column (`id`, `uuid`, `created`, …).
- `options` is stored as a comma separated list with no escape: a value with a comma is refused.
- A new `name` changes the API name of the column, with the same effects as a title; the answer
  carries `previousApiName`.
- A `type` change that changes the database type (table below) is accepted only when every value
  already in the column can be converted, see [Type changes](#type-changes).

`DELETE` removes the column from the definition. Its values stay in the data table and are not served.

| Types | Database type |
|---|---|
| `integer`, `integer-listofvalues`, `autoincrement` | integer |
| `float` | decimal |
| `date` | date |
| `datetime` | timestamp |
| `textarea`, `html-textarea` | long text |
| `string`, `string-listofvalues`, `phonenumber`, `hyperlink`, `formula`, `query`, `lookup` | text, 250 |

`GET /worktable-field-types` returns this list with the translated labels.

### Type changes

When the database type changes, every value of the column must fit the new one. Empty values always
do, and are stored as `NULL` in the types that are not text.

| New database type | Accepted values |
|---|---|
| integer | whole numbers, with an optional sign, in the 32 bit range |
| decimal | numbers with `.` as decimal separator |
| date | `YYYY-MM-DD`, an existing date |
| timestamp | `YYYY-MM-DD HH:MM:SS` |
| long text | any |
| text, 250 | at most 250 characters |

Otherwise the answer is `409` and nothing changes. There is no way to force it:

```json
{ "message": "3 rows have values that cannot be converted", "column": 41, "invalidRows": 3 }
```

The check runs on `PATCH` and again on apply, because rows can be written in between: the column keeps
its old database type until then.

### POST /worktables/{id}/apply

Creates or updates the data table, keeping the rows, and rewrites the generated scripts. It can be
repeated when nothing is pending. `409` when an earlier update left rows in the temporary table (SQLite).

On SQLite the table is copied, recreated and filled again, not in one transaction: rows written
meanwhile can be lost.

### POST /worktables/{id}/empty

**Deletes every row** and recreates the data table from the definition. No confirmation parameter, as
for `DELETE`. The classic pages call it *Rebuild*.

### Categories

There are nine, pre-created as pages `cf_app.php?cat1` … `cat9`: they can be renamed
(`title`, `description`, in the current language), not added or deleted. A category shows in the menu
only while a worktable uses it.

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

1. `GET` endpoints.
2. `PATCH` of worktables and categories (no change of structure).
3. Columns and apply.
4. Create, delete, empty.

## Defects of the current code

To fix before the API exposes these operations.

Reproduced on SQLite (2026-12-24): deleting a worktable leaves the rows of its removed columns in
`camila_worktables_cols`.

Following from it, by reading the code only: the id of the last worktable is given again to the next
one (`max(id) + 1`), which would inherit those rows. A new column with the same database name would
then make the creation of its table fail.

## To check while implementing

- Two creations at the same time can get the same id.
- Apply has been followed on SQLite. On other databases the table is altered instead of recreated,
  so type changes need their own tests.

## Decisions

Taken on 2026-12-24.

| Question | Decision |
|---|---|
| Renaming a worktable or column that others refer to | allowed; the answer reports the old API name |
| Type change that changes the database type | allowed when all the values can be converted; no forcing |
| Ids above 99 | refused; ids are still given as `max(id) + 1` |
| Confirmation of delete and empty | none in the API; the client asks the user |
