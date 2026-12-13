# API — Schema & Metadata

Endpoints for introspecting table structure, permissions, and sequences.

Base path: `/<app>/cf_api.php`

---

## GET /columns

List all accessible tables with their column definitions.

**Response (200):**

```json
{
  "tables": [
    {
      "name": "volontari",
      "type": "table",
      "columns": [
        { "name": "id",          "type": "integer", "pk": true,  "nullable": false },
        { "name": "nome",        "type": "varchar", "pk": false, "nullable": true  },
        { "name": "cognome",     "type": "varchar", "pk": false, "nullable": true  },
        { "name": "data-inizio", "type": "date",    "pk": false, "nullable": true  }
      ]
    }
  ]
}
```

---

## GET /columns/{table}

Column definitions for a single table.

**Response (200):**

```json
{
  "name": "volontari",
  "type": "table",
  "columns": [
    { "name": "id",     "type": "integer", "pk": true,  "nullable": false },
    { "name": "nome",   "type": "varchar", "pk": false, "nullable": true  },
    { "name": "cognome","type": "varchar", "pk": false, "nullable": true  }
  ]
}
```

**WorkTableClient:**

```js
api.describe('volontari').then(schema => console.log(schema.columns));

// table-bound:
api.table('volontari').describe();
```

---

## GET /permissions/{table}

Returns what the current user may do with a table. Administrators can do everything; for the others
the rules are the sheet settings *allow insert*, *allow changes* and *allow deletion*. Reading is
always allowed (which records are seen is decided by group visibility).

**Response (200):**

```json
{
  "table": "volontari",
  "id": "3",
  "can": { "create": true, "read": true, "update": true, "delete": false }
}
```

**The records API enforces the same rules**, whatever the client: a refused write answers `403`.

| Request | Needs |
|---|---|
| `POST /records/{table}` | `create` |
| `PUT`, `PATCH /records/{table}/{id}` | `update` |
| `DELETE /records/{table}/{id}` | `delete` |
| `POST /attachments/{table}/{id}` | `update`, or `create` when the record has no attachment yet |
| `DELETE /attachments/{table}/{id}` | `update` |

The MCP tools go through the same routes. Plugin routes (`api/handlers.inc.php`) write on their own and
have to check for themselves.

**WorkTableClient:**

```js
api.permissions('volontari').then(p => console.log(p));

// table-bound:
api.table('volontari').permissions();
```

---

## GET /sequence/{table}

Returns the next available sequence ID for the table. Used when you need to pre-generate an ID before creating the record (e.g. for file upload paired with record creation).

**Response (200):**

```json
{ "nextId": 100042 }
```

**WorkTableClient:**

```js
api.sequence('volontari').then(s => console.log(s.nextId));

// table-bound:
api.table('volontari').sequence();
```

---

## GET /openapi

Returns the OpenAPI 3.0 specification for all accessible endpoints and tables. Useful for auto-generating clients or exploring the API schema.

**Response (200):** OpenAPI 3.0 JSON document.

---

## Notes

- Column names in responses use the same **kebab-case** mapping as the records API (see [records design](../records/design.md#table-and-column-name-mapping)).
- The columns listed here reflect only the columns **not** excluded by the authorization middleware. Internal columns (`created`, `last_upd`, `grp`, `mod_num`, `is_deleted`, etc.) are never exposed.
