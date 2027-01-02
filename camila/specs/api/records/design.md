# API — Records (CRUD)

Base path: `/<app>/cf_api.php/records`

All endpoints require a valid session (cookie) or API key header. Responses are JSON.

---

## Table and column name mapping

Camila table and column names use spaces and mixed case (e.g. `"Volontari Preaccreditati"`, `"Data Inizio"`). The API converts them to **kebab-case lowercase**:

| Camila name | API name |
|---|---|
| `Volontari Preaccreditati` | `volontari-preaccreditati` |
| `Data Inizio` | `data-inizio` |
| `SERVIZI` | `servizi` |

---

## Authorization

### Excluded columns (hidden by default)

The following internal columns are excluded from all API responses and ignored on write:

`created`, `created_by`, `created_by_name`, `created_by_surname`, `created_src`,
`last_upd`, `last_upd_by`, `last_upd_by_name`, `last_upd_by_surname`, `last_upd_src`,
`grp`, `mod_num`, `is_deleted`, `cf_bool_is_selected`, `cf_bool_is_special`

### Control parameters

| Parameter | Effect |
|---|---|
| `?_sys=1` | Include system/audit columns in responses and accept them on write |
| `?_replica=1` | Full replica mode: implies `_sys=1` + skips auto-generation of `id` and audit fields on INSERT |

**Both are admin only** (user group empty or `CAMILA_ADM_USER_GROUP`). For any
other user a request carrying either flag is refused as `1001 Table not found`
(the `authorization.tableHandler` hides the table), rather than served without
the flag: a replica tool silently falling back to normal mode would get new ids
and rewritten audit fields. Without the restriction any user could forge
`created_by` / `last_upd_by` and choose record ids.

**`?_sys=1`** — expose system columns for read and write:

```
GET /records/volontari?_sys=1
GET /records/volontari/abc123?_sys=1
```

**`?_replica=1`** — replica mode for `_worktable` tables. On INSERT, Camila normally generates `id` via sequence and sets all audit fields automatically. With `_replica=1` those auto-generated values are skipped: whatever you pass in the body is written as-is.

```
POST /records/volontari?_replica=1
{
  "id": 100042,
  "nome": "Mario",
  "cognome": "Rossi",
  "created":            "2025-01-01T10:00:00",
  "created_by":         "admin",
  "created_by_name":    "Mario",
  "created_by_surname": "Rossi",
  "last_upd":           "2025-06-01T08:30:00",
  "last_upd_by":        "admin",
  "mod_num":            3
}
```

> `_replica=1` has no effect on UPDATE or DELETE — only INSERT behaviour changes.

### Excluded tables

Tables whose name ends in `_camila_users` or `_camila_files` are not accessible.

---

## GET /records/{table}

List records with optional filtering, sorting, pagination, and column selection.

**Query parameters:**

| Parameter | Type | Description |
|---|---|---|
| `filter` | string (repeatable) | AND filter: `column,operator,value` — see operators below |
| `filter1` … `filterN` | string | OR filter group: `column,operator,value` |
| `include` | string | Comma-separated column names to return |
| `exclude` | string | Comma-separated column names to omit |
| `order` | string (repeatable) | `column,asc` or `column,desc` |
| `size` | int | Max records to return (default: all) |
| `page` | string | `number` or `number,pageSize`, 1-based (page size 20 when not given) |

**Response (200):**

```json
{
  "records": [
    { "id": 100000, "nome": "Mario", "data-inizio": "2025-06-01" }
  ]
}
```

With `page` the response also has `results`, the number of matching records.

### Filter operators

| Operator | Meaning | Example |
|---|---|---|
| `eq` | equal | `nome,eq,Mario` |
| `neq` | not equal | `stato,neq,chiuso` |
| `lt` | less than | `eta,lt,18` |
| `le` | less than or equal | `eta,le,18` |
| `gt` | greater than | `eta,gt,65` |
| `ge` | greater than or equal | `eta,ge,65` |
| `cs` | contains string | `nome,cs,mar` |
| `sw` | starts with | `nome,sw,Mar` |
| `ew` | ends with | `nome,ew,io` |
| `is` | IS NULL (a value, if given, is ignored; `nis` = IS NOT NULL) | `note,is` / `note,nis` |
| `in` | in list | `stato,in,attivo,sospeso` |
| `bt` | between (two values) | `eta,bt,18,65` |

Prefix `n` negates: `ncs` = does not contain, `nbt` = not between, etc.

In `cs`, `sw` and `ew`, `%` and `_` are characters like the others. Frameworks before 2027-01-02 find
nothing for them on SQLite and GrugletDB.

An unknown operator (for example `gte` or `lte`) is refused with `422`, code `1013`
(`Input validation failed for 'filter operator gte'`). Frameworks before 2026-12-13 drop the condition
instead, and return unfiltered rows.

A filter without an operator (`filter=nome`) is refused in the same way
(`Input validation failed for 'filter without operator: nome'`). An empty `filter=` is no filter.

A filter, or `distinct/{column}`, on a column that does not exist answers `404`, code `1005`
(`Column 'nope' not found`).

### AND filters (all must match)

```
GET /records/volontari?filter=stato,eq,attivo&filter=organizzazione,cs,CRI
```

### OR filters (any must match)

OR filters use numbered keys (`filter1`, `filter2`, …):

```
GET /records/volontari?filter1=organizzazione,eq,CRI&filter2=organizzazione,eq,VVF
```

### Sorting

```
GET /records/volontari?order=cognome,asc&order=nome,asc
```

### Pagination

```
GET /records/volontari?page=2,50
```

This is records 51-100. `size` does not set the page size: it caps the number of records returned.

### Column selection

```
GET /records/volontari?include=id,cognome,nome,organizzazione
GET /records/volontari?exclude=note,payload
```

Unknown names are ignored as long as one column is left. A selection with no column answers `404`, code
`1005`, naming the unknown columns (`Column 'nope' not found`), or `422`, code `1013`, when there is nothing
to name (`include=`, or `exclude` removing all of `include`). The same applies to reading a single record.

---

## GET /records/{table}/{id}

Read a single record by primary key.

**Response (200):**

```json
{ "id": 100000, "nome": "Mario", "cognome": "Rossi" }
```

**Errors:** `404` if not found.

---

## POST /records/{table}

Create a new record. Body is a JSON object with field values. Returns the new record's id.

```json
{ "nome": "Mario", "cognome": "Rossi", "organizzazione": "Croce Rossa" }
```

**Response (200):** the new `id` (string or integer).

---

## PUT /records/{table}/{id}

Update a record. Only the columns in the body are changed; send `null` to empty one.

```json
{ "cognome": "Bianchi", "note": null }
```

**Response (200):** number of affected rows.

---

## PATCH /records/{table}/{id}

**Increment**, not a partial update: each value in the body is added to the column.

```json
{ "quantita": 5 }
```

**Response (200):** number of affected rows.

---

## DELETE /records/{table}/{id}

Delete a record by primary key.

**Response (200):** number of deleted rows: `0` when there is no such record, or the user may not see it.

---

## GET /records/{table}/distinct/{column}

Return distinct (unique) values for a single column. Supports the `filter`, `order`, `size` and `page` query params of the list endpoint. The values are sorted
ascending unless `order={column},desc`; ordering by another column is ignored. With `page`, `results` is the
number of distinct values, the empty one included. Frameworks before 2026-12-13 ignore `order`, count the
records in `results`, and in UUID mode answer one row per record.

**Response (200):**

```json
{
  "records": [
    { "organizzazione": "Croce Rossa" },
    { "organizzazione": "Protezione Civile" }
  ]
}
```

---

## Sanitation

Empty strings sent for numeric, date, time, datetime, timestamp, or boolean columns are automatically converted to `null` by the sanitation middleware. This prevents type errors on strict databases.

---

## Browser client

See [WorkTableClient](../worktable-client.md).
