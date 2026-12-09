# Worktable queries: additional filters from the request

`CamilaWorkTable::parseWorktableSqlStatement()` resolves the `${SHEET}` and
`${SHEET.COLUMN}` references of a worktable query (reports, PDF templates,
dashboards) into physical table and column names. A query can also contain
filter placeholders that a request fills in:

| Request parameter | Placeholder in the query |
|---|---|
| `camila_worktable_add_filter` | `${Filtro addizionale}` (en: *Additional filter*) |
| `camila_worktable_add_child_filter_1` .. `_3` | `${Filtro addizionale figli 1}` .. `3` |

The placeholder name is the translation of `camila.worktable.additional.filter`
or `camila.worktable.additional.child.filter`, followed by the number.

## 1. Accepted form

The parameter is **not** SQL. It must match, as a whole:

```text
 AND ${SHEET.COLUMN} = 'value'
```

* Case and spacing around `AND`, `=` and inside `${…}` are free.
* A quote inside the value is written doubled (`'L''alba'`).
* `SHEET.COLUMN` must be a column of a worktable, looked up like the template
  variables: spaces normalized, case ignored.

An empty parameter means no filter. Anything else ends on the error page
(*Accesso alla pagina non consentito*). It is not ignored, because an ignored
filter would hand out the unfiltered report.

## 2. What reaches the database

Only two things are taken from the parameter: the column reference and the
value. The filter is rebuilt as

```text
 AND <physical column> = <qstr(value)>
```

It is placed in the query as a MiniTemplator variable, so the value is inserted
in a single pass and a `${…}` inside it stays literal text. A placeholder
missing from the query is harmless: the filter is dropped, as before.

Before this, the parameter was pasted into the SQL text as it came, so any
logged-in user could run arbitrary SQL through a report URL. That included
reading the users table.

## 3. Callers

At the time of writing the only producer is the *segreteria-campo* plugin: the
per-shift PDF buttons in `pre-accreditations.inc.php` and `stampaUrl()` in
`views/pre-accreditations-summary/index.js`. Both filter the
`… PREACCREDITATI.TURNO` columns. `camila_worktable_add_filter` has no producer.

A new kind of filter (`LIKE`, `IN`, a range) needs the pattern in
`requestFilters()` widened explicitly. Never widen it back to free SQL.
