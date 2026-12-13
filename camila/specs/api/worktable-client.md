# WorkTableClient

The browser client of the records API: [camila/js/worktable-client.js](../../js/worktable-client.js).
Every method returns a `Promise`. This is the only reference of the client: plugin documentation links here.

The HTTP API behind it is described in [records](records/design.md), [schema](schema/design.md),
[attachments](attachments/design.md), [import](worktable-import/design.md) and [utilities](utilities/design.md).

`WorkTableClient` is a classic script, not an ES module: the page includes it before the module that uses it.
`CamilaUserInterface::mountMiniApp()` does this and fills `window.APP_CONFIG`.

```js
const client = WorkTableClient(window.APP_CONFIG);
```

| Option | Default |
|---|---|
| `baseUrl` | `""` (the URL of `cf_api.php`) |
| `apiKeyHeaderName`, `apiKeyHeaderValue` | none. In a page: `Authorization` / `PHPSESSID`, and the session cookie is the credential |
| `timeoutMs` | `20000` |
| `recordsPath`, `columnsPath`, `permissionsPath`, `sequencePath`, `tablesPath`, `attachmentsPath` | `/records`, `/columns`, … |

## Table and column names

The API uses the public names: lowercase, with `-` for spaces (`Volontari Preaccreditati` →
`volontari-preaccreditati`). See [records](records/design.md#table-and-column-name-mapping).

## Methods

Each table method exists in two forms: `client.table(name).list(query)` and `client.list(name, query)`.

| Method | Result |
|---|---|
| `list(query)` | `{ records: [...] }`, plus `results` (total count) when `page` is given |
| `read(id)` | the record |
| `create(data)` | the new id |
| `update(id, data)` | number of rows. Sends `PUT`: only the columns in `data` change |
| `remove(id)` | number of rows |
| `describe(query)` | `{ name, type, columns }`, see [Describe](#describe) |
| `permissions(query)` | `{ table, id, can: { create, read, update, delete } }` |
| `sequence(query)` | `{ table, id }`, where `id` is the next id of the table |
| `distinct(column, query)` | `{ records: [...] }` with one row per value, ascending unless `order` asks `desc` for that column |
| `uploadAttachment(id, file)`, `fetchAttachment(id)`, `hasAttachment(id)`, `listAttachments()`, `deleteAttachment(id)`, `attachmentUrl(id)` | see [Attachments](#attachments) |

Methods without a table:

| Method | What it does |
|---|---|
| `tables(query)` | `{ tables: [name, …] }`, the visible tables. With `{ metadata: "1" }` each one is `{ name, id, short_title }`; with `{ metadata: "1", count: "1" }` also `count` |
| `importTable(name, filepath, sheet)` | imports a spreadsheet already on the server (path relative to the application). Administrators only |
| `importTableUpload(name, file, sheet)` | imports a `File` chosen in the browser. Administrators only. Both imports answer `{ status, imported, failed, total }`; `sheet` is zero based |
| `call(method, path, body, query)` | any other route under `baseUrl`, e.g. a [plugin endpoint](../framework/plugin-endpoints.md) or `GET /whoami` |
| `filter(column, operator, ...values)` | builds `[column, operator, ...values]` |
| `negate(operator)` | prefixes `n` |

## list() query

```js
client.table("items").list({
  filters:   [client.filter("status", "eq", "active")],   // AND
  orFilters: { filter1: client.filter("type", "eq", "a"),
               filter2: client.filter("type", "eq", "b") },  // OR
  include:   ["id", "name"],          // or "id,name"
  exclude:   ["note"],
  order:     [["name", "asc"]],       // "asc" | "desc", several allowed
  size:      100,                     // maximum rows
  page:      [1, 50],                 // page 1 of 50 rows; or just 2
});
```

**Anything else is silently ignored.** `filter: { status: "active" }` returns the whole table.

In `include`, unknown names are ignored too, unless no column is left: then the request is refused (an
empty array included).

## Filter operators

| Operator | Meaning | Values |
|---|---|---|
| `eq` / `neq` | equal / not equal | 1 |
| `lt`, `le`, `ge`, `gt` | less than, less or equal, greater or equal, greater than | 1 |
| `bt` | between | 2 |
| `cs`, `sw`, `ew` | contains, starts with, ends with | 1 |
| `in` | in a list | 1 or more |
| `is` / `nis` | is NULL / is not NULL | none |

`n` in front negates any operator (`ncs`, `nin`, `nbt`).

Two traps:

* **`gte` and `lte` are not operators.** Use `ge` and `le`. An unknown operator is refused with `422`
  (code `1013`), and so is a filter without an operator; frameworks before 2026-12-13 return the whole table
  instead.
  A filter or `distinct()` on a column that does not exist is refused with `404` (code `1005`).
* **`is` ignores its value.** `filter(col, "is", "notnull")` returns the rows where `col` *is* NULL.
  Use `filter(col, "nis")`.

Whether text comparison is case-sensitive depends on the database.

## Describe

Besides the physical columns, `describe()` returns the worktable configuration of each one:

```json
{ "name": "tipologia", "type": "string-listofvalues", "dbType": "varchar",
  "length": 250, "nullable": true,
  "label": "TIPOLOGIA", "abbrev": "TIPOLOGIA", "sequence": 11,
  "required": false, "readonly": false, "unique": false, "visible": true,
  "maxlength": 255, "options": ["…"] }
```

| Key | Meaning |
|---|---|
| `name` | the public name of the column |
| `type` | the Camila field type, **an empty string for a plain text field**; the SQL type is then in `dbType` |
| `sequence` | the column order set on the worktable |
| `options` | the value list of a list column |
| `label` | present only when the framework adds the configuration |

A column without worktable configuration, such as `id` or `uuid`, has only the database description
(`name`, `type`, `length`, `nullable`, `pk`). `default` and `options` appear only when they are set.

## Attachments

One attachment per record, **images only**: the server checks the content and answers `400` to anything else.

```js
const t = client.table("volontari");
await t.uploadAttachment(id, file);        // → { url }
await t.hasAttachment(id);                 // → false | { mime, ext }
await t.fetchAttachment(id);               // → { blob, mime, ext }
await t.listAttachments();                 // → { ids: [{ id, mime, ext }] }
await t.deleteAttachment(id);
```

`attachmentUrl(id)` carries no authentication header and downloads the file: do not use it in `<img src>`
or `<a href>`. To show an image, use `fetchAttachment()` with `URL.createObjectURL()`, and revoke the object
URL when done.

## Errors

A non-2xx answer rejects with an `Error`:

| Property | Content |
|---|---|
| `err.message` | `"HTTP 403"` |
| `err.status` | `403` |
| `err.payload` | the API answer, `{ code, message }`, or text when it is not JSON |

A timeout rejects with `err.name === "AbortError"` and no `status`. A failed `fetchAttachment()` has no
`payload`. `hasAttachment()` does not reject: it resolves to `false` for any status but 200, so a missing
attachment, a refused permission and a lost session look the same. How a page handles these:
[plugin SPA guidelines](../framework/plugin-spa-guidelines.md#10-errors-and-session).
