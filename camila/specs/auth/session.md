# Login sessions: how long they last

| Limit | Default | Constant in `var/config.php` |
|---|---|---|
| Time without requests | 12 hours | `CAMILA_SESSION_IDLE` (seconds) |
| Time since the login, whatever the activity | 24 hours | `CAMILA_SESSION_MAX` (seconds) |

A `CAMILA_SESSION_DURATION` shorter than the second limit still wins (it also dates some cookies, so it is
not used to lengthen a login). Code: `auth.class.inc.php` (`CamilaAuth`), `header.php`.

A session also ends when the browser is closed (the cookie has no expiry date), on sign-out, when the same
user signs in elsewhere (one session per user, `users.session_id`) and on a password or MFA reset.

## The cookie
The session cookie is `CAMILA` + 16 hex digits of the application folder and the address (`Host`, port
included), not `PHPSESSID`: browsers keep cookies per host name only, so two installations on one host (two
ports, or two folders) would otherwise take each other's session. Code that needs the name asks
`session_name()`. The `Authorization: PHPSESSID` header the pages send to the API is only a marker: its value
is not read.

## How the limits are applied
- **Time since the login**: `users.session_end`, written at login. Checked by the API and by the PHP pages
  (until 2026-12-13 by the API only).
- **Time without requests**: `$_SESSION['camila_last_seen']`, refreshed by every request. Past the limit the
  session forgets the user and gets a new id, so neither pages nor API recognise it. The sign-in page says
  the session expired (`camila.login.sessionexpired`); the API answers `1012`.
- **Session files** (`save_handler = files`) are kept in `var/sessions`, apart from PHP's shared folder, where
  by default they could be removed after 24 idle minutes. `var/` must be denied by the web server, as it
  already must for the database. Other handlers only get `session.gc_maxlifetime`.

Requests a page makes by itself (polling) count as activity: such a page stays signed in until the second
limit.

API tokens and OAuth tokens have their own rules and are not affected.
