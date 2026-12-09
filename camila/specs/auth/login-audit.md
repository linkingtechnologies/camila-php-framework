# Login audit

One row per authentication event, successful or not. **Off by default.**

Code: `login_audit.class.inc.php` (`CamilaLoginAudit`), table `camila_login_audit.xml`.
Reading: `GET cf_api.php/login-audit` (administrators only) and the **Accessi** tab of the users page
(`admin/app-users.js`, `?admin&dashboard=users`).

## 1. Switching it on and off

| What | How |
|---|---|
| Enable | `php cli.php login-audit enable` — creates the table and writes `define('CAMILA_LOGIN_AUDIT', true);` in the application config; applies from the next request |
| Disable | `php cli.php login-audit disable` — rows stay in the table |
| Status | `php cli.php login-audit status` — on/off, row count, oldest and newest (UTC) |
| Purge | `php cli.php login-audit purge [days]` |
| Retention | `CAMILA_LOGIN_AUDIT_DAYS` (default 365). Rows older than that are also removed opportunistically, on about 1 write in 200 |

With the constant undefined or false, `CamilaLoginAudit::record()` returns at once: no query, no table.
The template `var/config.php` does not define it.

## 2. Events

| Event | Channel | When | `reason` |
|---|---|---|---|
| `login_ok` | `web`, `openid` | a web session is created (`camila_login_complete`, the only place) | `password`, `mfa`, `recovery`, `openid` |
| `login_fail` | `web`, `openid` | web or OpenID login refused | `unknown_user`, `bad_password`, `openid_failed`, `no_app_user` |
| `mfa_required` | `web` | password right, second factor asked | `verify`, `enroll` |
| `mfa_fail` | `web` | wrong code | `wrong_code`, `too_many`, `wrong_code_locked` |
| `mfa_locked` | `web` | code refused because the user is locked | `locked` |
| `api_login_ok` / `api_login_fail` | `api` | `POST cf_api.php/login` | fail: `unknown_user`, `bad_password` |
| `apikey_fail` | `api` | an `X-API-Key` that matches no user (not a stale browser session) | `unknown_key` |
| `oauth_allow` / `oauth_deny` | `oauth` | decision on the MCP consent page | allow: the granted scope |
| `logout` | `web` | `CamilaAuth::logout` with a user logged in | — |

`apikey_fail` is anonymous and unlimited, so it is **throttled**: at most one row per event and
address per minute.

## 3. What is stored

`id`, `ts` (UTC, `gmdate`), `event`, `channel`, `username`, `user_id`, `ip`, `user_agent` (200), `reason`.

* **Never a password, a token or an API key.** The key presented in `apikey_fail` is not recorded.
* `username` is what was typed (a failed login has no user id), control characters removed, cut to 64
  characters. A user who types the password in the name field leaves it there: the log is for
  administrators only, and the cut limits the damage.
* `ip` is `REMOTE_ADDR`: behind a reverse proxy that is the proxy's address.
* The table is in the **application** database, also with `CAMILA_AUTH_DSN` set (tested): the audit
  describes the application's logins and must not depend on a store shared by several applications.

## 4. Failure behaviour

`record()` swallows every `Throwable`: a broken audit never blocks a login. The table is created
lazily on first write (as the MFA table). Reading never creates it: with the audit off and no table the
endpoint answers `{enabled:false, records:[], results:0}`.

## 5. The page

`GET /login-audit` → 403 for non-administrators. Parameters: `username` (contains, case-insensitive,
`%` and `_` literal), `event`, `result` (`ok`|`fail`), `from`, `to` (dates, UTC), `ip`, `page`, `size`
(1–200). Newest first; answer `{enabled, records, results}`.

The users page has two tabs, **Utenti** and **Accessi**; each user row has an **Accessi** button that
opens the log filtered on that user. Times are shown in the browser's time zone. With the audit off the
tab says how to enable it; old rows, if any, are still shown.

## 6. Limits

* Whoever can write to the database can alter or delete the rows: this is a consultation log, not
  tamper-proof evidence. A file or syslog sink would be the next step if that is needed.
* The throttle is per address; many addresses can still produce a row each per minute.
* `AUTOINCREMENT` in the XML schema was exercised on SQLite only (not on MySQL or PostgreSQL).
* Tested: single and separate auth DB, every event, throttle, truncation, filters, injection text,
  non-admin refusal, purge, CLI, the page in a browser. Not tested: MySQL/PostgreSQL, a reverse proxy.
