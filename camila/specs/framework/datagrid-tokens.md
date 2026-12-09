# Datagrid: signed record keys (`camila_token`)

The PHP datagrid (`camila/datagrid/`) names the record to edit, delete or move
with a serialized key in the request (`camila_update`, `camila_delete`,
`camila_move`) and, once a form is submitted, in hidden fields
(`<table>_sess_key`, `<table>_sess_mode`). A request-supplied key could point at
any record, so every key is **signed** for the current session and checked
before it is used.

## 1. The token

```php
camila_token($n)              // hash_hmac('sha256', $n, session_id())
camila_token_valid($n, $tok)  // hash_equals; false for a missing or non-string $tok
```

Both live in `camila/camila.php`. The token is an HMAC keyed by the session
id: it binds a link to the session that produced it without putting the
session id in the URL. A link stops working after a new login (new session).
This was already the case before the HMAC.

## 2. Edit, delete and move links

The link carries the raw value and `&camila_token=camila_token(<raw value>)`.
It is built in `db_table.class.php`, `report.class.php`,
`selectform.class.php` and `fs_report.class.php`.

It is checked on the raw request value:

| Where | Parameters | Exempt |
|---|---|---|
| `db_form::process()`, when there is no `selform` | `camila_update`, `camila_delete` | `camila_update=new` |
| `selectform::process()` | `camila_update`, `camila_delete` | `camila_update=new` |
| `fs_report` | `camila_update`, `camila_move`, `camila_delete` | `new`, `newdir` |

A failed check ends in `camila_error_page` (*Accesso alla pagina non consentito*).

## 3. Submitted forms

`db_form::draw_header()` emits three hidden fields:

```text
<table>_sess_key    serialize($this->keyvalue)
<table>_sess_mode   insert | update | delete
<table>_sess_token  camila_token(<mode> . '|' . <sess_key>)
```

`db_form::process()` checks `<table>_sess_token` **before** validation and
before `update_data()` or `delete_data()` run, for every mode, insert included.
Because the mode is part of the signed value:

* a key from another record cannot be posted;
* an update form cannot be turned into a delete.

Anything that posts to a `db_form` without drawing it first must reproduce all
three fields. At the time of writing nothing in the framework, its templates or
the plugins does this.

## 4. Readers that do not act

These read `camila_update` only to work out a default value, and never write:

* `worktable_get_parentid()` in `templates/worktable.inc.php` and in every
  generated `var/worktables/*_worktable<N>.inc.php`;
* `CamilaWorkTable::parseWorktableSqlStatement()`, for the parent id variable.

They use `camila_update` only when its token is valid. Because the parent id is
pasted verbatim into SQL text, it is accepted only when it is a plain integer
(`ctype_digit`); anything else becomes empty. `field.php` reads the key for the
*unique* check, and by then `db_form` has already verified it.

The generated worktable scripts are copies of the template: after a change to
`worktable_get_parentid()`, existing installations need their worktable scripts
regenerated, or patched in the same way.
