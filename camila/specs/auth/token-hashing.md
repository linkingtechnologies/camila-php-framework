# API tokens kept as hashes (`CAMILA_AUTH_TOKEN_HASHING`)

`users.token` is a static credential: whoever presents it is the user (header
`X-API-Key`, MCP clients; the `?camila_login_token=` login is disabled). It used to be stored in clear,
so a copy of the users table — a backup, a SQL injection, a shared export — was
a list of working keys. With `CAMILA_AUTH_TOKEN_HASHING` the table holds only
`sha256:<hex>` and the token itself is known to its owner alone.

Default **off**: nothing changes until an administrator turns it on.

## 1. Format

```
users.token = "sha256:" . hash('sha256', $token)      # hashing on
users.token = $token                                  # hashing off, or not migrated yet
```

Why a plain SHA-256 and not `password_hash()`: a token is 160 bits or more of
randomness (`bin2hex(random_bytes(40))`, a UUID, the "Genera" button), so there
is nothing to brute-force and no use for a salt or a slow function. And the
lookup stays one equality test on an indexed column, which `password_hash()`
cannot give (its output differs on every call). A token **chosen by a person**
(`set-by-admin-1`) is another matter: hashing protects it only as much as it is
hard to guess. Use "Genera".

The helpers live in `camila/api_token.inc.php` (loaded by `camila.php`, and by the
CLI on its own):

| Function | Does |
|---|---|
| `camila_api_token_hashing()` | the constant is defined and true |
| `camila_api_token_is_hashed($v)` | `$v` starts with `sha256:` |
| `camila_api_token_hash($t)` | `sha256:<hex>` |
| `camila_api_token_store_value($t)` | what to write: the hash when hashing is on; an empty value stays empty (clears the token); a value that already is a hash is kept (idempotent: an edit form shows what is stored) |
| `camila_api_token_lookup_values($presented)` | the stored values a presented token may match: `[hash, token]` with hashing on (the second until the row is migrated), `[token]` otherwise, **`[]`** if the value is empty or already looks like a stored hash |

The last rule matters: a presented `sha256:…` is never a token, so whoever read
the table cannot present the hash as the credential.

## 2. Who writes `users.token`

| Writer | Change |
|---|---|
| `POST cf_api.php/login` | generates the token, stores `store_value($token)`, **returns the token in clear** in the response (the only time it exists in clear) |
| `CamilaAuth::updateUser()` (`PATCH /users/<name>`, the SPA users page) | stores `store_value()` in the application table (see §4 for a separate authentication store) |
| `admin/users.php` (PHP form) | `onupdate` / `oninsert` hooks hash the field before the write; the field shows the stored hash on edit and saving it unchanged does not hash it again. Writes the application table only, like the password field of that form |
| SQL by hand | a token in clear is accepted and migrated (§3) |

## 3. Who reads it, and the migration

* **API** (`ApiKeyDbAuthMiddleware`, `X-API-Key`): the condition is
  `token = hash OR token = presented` (`apiKeyCondition()`), built only for a real
  token lookup — not for the browser session (`Authorization` → `session_id`) and
  not for the OAuth MCP principal (id).
* **Token login** (`header.php`, `?camila_login_token=`): **disabled 2026-12-09**, every
  use of the parameter is commented out (five spots, marked in the file). The
  hash-aware query and the migration are kept there as comments.
* **Lazy migration.** A row that matched **in clear** is rewritten as its hash
  on the spot, by both readers (`upgradeLegacyToken()`; the update in `header.php`).
  A failure to migrate never fails the request. Turning the option on therefore
  breaks nobody: every token keeps working and disappears from the table the first
  time it is used.
* **`php cli.php api-tokens hash`** migrates every row at once (the tokens nobody
  has used yet are the ones still readable).

Both readers still accept a token in clear when hashing is **off**, so turning it
off again needs no step — but see §6.

## 4. Separate authentication store (`CAMILA_AUTH_DSN`, `CAMILA_AUTH_TABLE_USERS`)

Hashing **does not change where a token is read or written**: every reader and
writer uses the same connection and table it used before. Only the comparison
(§3) and the stored value (§2) change.

| Path | Store, unchanged |
|---|---|
| `header.php` token login | `CAMILA_TABLE_USERS` on the authentication connection (`$dbAuth`); the lazy migration updates that same row |
| API, external-driver branch | the store the `apiKeyDbAuth.driver` settings point at; the lazy migration updates the row there |
| API without a driver | the application table |
| `POST /login` | where it wrote before |
| `updateUser()` (`PATCH /users/*`) | the application table only |

Known, **pre-existing** inconsistencies with a separate authentication store,
deliberately left alone: `updateUser()` and `admin/users.php` write the token to
the application table while the external-driver API and the token login read the
authentication store, and `header.php` names its table `CAMILA_TABLE_USERS` rather
than `CAMILA_AUTH_TABLE_USERS`. With a separate store a token set from the users
page is therefore not seen by those readers; it has to be written to the
authentication store directly. Hashing neither causes nor fixes this.

## 5. Command line

```
php cli.php api-tokens status     # per store: how many hashed, how many in clear
php cli.php api-tokens hash       # hash every token in clear in the application's users table
php cli.php api-tokens enable     # CAMILA_AUTH_TOKEN_HASHING = true in the app config
php cli.php api-tokens disable    # = false
```

`status` and `hash` visit **the application's users table only**. A separate
authentication store (§4) is never touched by the command: its rows are migrated
one by one, when used.

## 6. Operating notes

* **Order matters when several applications share the authentication database.**
  An application still on the old code compares `token = <presented>`; once another
  one has hashed the rows its keys stop working. Update every application first,
  then turn the option on (`enable` prints the reminder).
* **Hashes cannot be turned back.** After `disable`, a user whose row is hashed
  needs a new token (rows still in clear keep working).
* **`POST /login` still replaces the token** of the user on every call, as before:
  one token per user. With hashing on the old one cannot even be shown again. See
  `mfa/design.md` §12 decision 8 for the open question on MFA users.
* A token that starts with `sha256:` is refused whatever the setting.
* `users.token` is also what `?mcp=1` / `X-API-Key` read for the MCP endpoint
  (`specs/mcp/design.md`): clients keep sending the same value.
* Application on SQLite with a separate authentication file: the API does not use
  the external-driver branch (it needs a server database), so it reads the
  application table; `updateUser()` keeps both in step.

## 7. How it was verified

Harness: a copy of the plugin app on SQLite, `php-cgi` driven by shell scripts,
two users (`admin1`, `oper1`), a second SQLite file as authentication store, and a
copy of `cf_api_controller` that sets `dbAuth.driver` / `apiKeyDbAuth.driver` to
`sqlite` to run the external-driver branch.

* Hashing off: key and token login with a clear token, `POST /login` — unchanged.
* Hashing on: clear token still works and is migrated; second use through the
  hash; the stored hash, the bare digest and `sha256:` are refused; `POST /login`
  returns the token and stores the hash and the previous token stops working;
  `PATCH /users/*` stores a hash, an empty value clears the token (not the hash of
  an empty string); the admin PHP form stores a hash and keeps it on a second save.
* Separate store: token login reads the authentication connection (a token only in
  the application file is refused); the external-driver branch migrates a clear row
  in the authentication store only; `POST /login` through it stores the hash there;
  `api-tokens status|hash` act on the application table; `enable`/`disable` write the define.
* Not tested: a real MySQL/PostgreSQL authentication database (the same branch ran
  on SQLite), multi-application shared authentication database, a browser session.
