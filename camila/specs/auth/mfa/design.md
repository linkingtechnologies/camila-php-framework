# Multi-factor authentication (TOTP)

Status: **phases 1–3 implemented** (core, table, CLI; two-step web login with
forced enrollment; user page, admin reset from the web) on 2026-12-08 in this
installation. Phase 4 (passkeys) not started. Written 2026-12-08.

Adds a second factor to the Camila web login: after the password, a 6-digit
code from an authenticator app (TOTP, RFC 6238), with one-time recovery codes
as the way out. Everything is written in-house: no Composer package, no
external service. PHP built-ins only (`hash_hmac`, `random_bytes`,
`openssl_encrypt`, `password_hash`), plus the QR encoder already shipped in
`lib/qrcode`.

---

## 1. Goals and non-goals

Goals

- A stolen or guessed password alone no longer opens a Camila session for the
  users who have MFA.
- Works **offline**: field laptops (local nginx, no internet) must keep working.
  The phone needs no network either.
- **Off by default.** An installation that does not configure it behaves
  exactly as today.
- Mandatory for some groups (default: admin), optional for everyone else.
- Every path that creates a web session goes through the second factor, or is
  explicitly listed as an exception (§8).

Non-goals

- SMS or e-mail codes: they need a gateway or a mail server, and field laptops
  are often offline.
- WebAuthn / passkeys for now: browsers allow them only in a secure context
  (HTTPS or `localhost`), so a field laptop reached as `http://192.168.x.x`
  could not use them; and without libraries the CBOR/COSE attestation parsing
  is a large piece of code. A later phase for HTTPS servers (§13).
- MFA for API keys (`X-API-Key`, `?mcp=1`): they are static secrets by design
  (§8).

---

## 2. Algorithm

TOTP as every authenticator app implements it by default:

| Parameter | Value |
|---|---|
| Hash | HMAC-SHA1 (RFC 4226 dynamic truncation) |
| Digits | 6 |
| Period | 30 s, counted from the Unix epoch |
| Secret | 20 random bytes (`random_bytes(20)`), shown as base32 (RFC 4648, no padding): 32 characters |

```php
function camila_totp(string $secret, int $step): string {
    $mac = hash_hmac('sha1', pack('J', $step), $secret, true);   // 8-byte big-endian counter
    $o   = ord($mac[19]) & 0x0F;
    $n   = (unpack('N', substr($mac, $o, 4))[1] & 0x7FFFFFFF) % 1000000;
    return str_pad((string) $n, 6, '0', STR_PAD_LEFT);
}
```

**Verification**

1. Normalise the input: drop spaces; it must be exactly 6 digits, otherwise
   try it as a recovery code (§5).
2. `$now = intdiv(time(), 30)`. Compare with `hash_equals()` against the codes
   of steps `$now - W … $now + W`, `W = CAMILA_MFA_WINDOW` (default 1, i.e.
   ±30 s). Check every step even after a match (constant work).
3. The matching step must be **greater than** the user's `last_step`: a code
   already used (or an older one) is refused, so a code seen over a shoulder
   or in a proxy log cannot be replayed within its 90-second life.
4. On success store `last_step = matched step`, reset the failure counter.

Test vectors: RFC 6238 Appendix B (SHA1 rows, secret
`12345678901234567890`, truncated to 6 digits) go in the test plan.

**Enrollment URI** (what the QR code encodes):

```
otpauth://totp/<issuer>:<username>?secret=<BASE32>&issuer=<issuer>&algorithm=SHA1&digits=6&period=30
```

`<issuer>` = `CAMILA_MFA_ISSUER`, default `CAMILA_APPLICATION_NAME`;
label and issuer are `rawurlencode`d. The QR is rendered server-side with
`lib/qrcode` (`QRcode::displayPNG()`, into a `data:` URI or a no-store image
response), never by a third-party QR service: the secret must not leave the
server. The base32 secret is also shown as text, in groups of four, for manual
entry.

---

## 3. Configuration

In the app config, `CAMILA_VAR_ROOTDIR/1270014001.inc.php` (after a vardir
rotation that is `var-<hash>/`, not `var/`). Nothing defined → feature off.
`php cli.php mfa enable` writes the switch (§7); the other constants are
optional and added by hand.

```php
// Turns MFA on for this app. Without it nobody is ever asked for a code,
// even users who enrolled earlier.
define('CAMILA_MFA_ENABLED', true);

// Groups that must use MFA (comma separated). Default: the admin group.
// An empty grp counts as the admin group, as everywhere in Camila.
define('CAMILA_MFA_REQUIRED_GROUPS', 'admin');

// Optional.
define('CAMILA_MFA_ISSUER', 'Segreteria Campo');  // name shown in the app
define('CAMILA_MFA_WINDOW', 1);                   // ± steps of 30 s accepted (max 4)
```

Users outside the required groups may enroll from their own page (§6) and are
then asked for the code like everyone else. Users in a required group who have
not enrolled are **forced** through enrollment right after the password (§4.3).

Totem accounts (plugin convention: username starting with `totem`) are not in
the admin group, so the default leaves them alone; the framework does not need
to know about them.

---

## 4. Login flow

### 4.1 Today

`camila/header.php`, block `// tentativo di accesso`: one of five credential
types is checked (username + password, challenge login, name + surname +
password, `camila_login_token`, OpenID), the matched row is read again by
username, then in one go:

1. `$_CAMILA['user…']` filled;
2. any user bound to the current session id is unbound;
3. `regenerateSessionId()`;
4. `users.session_id = session_id()`, `session_end`, `output`, `lang`;
5. "remember session" cookie;
6. `putUsernameIntoSession()`;
7. redirect to `camila_redirect` (sanitized) or fall through to the page.

Being logged in, for pages and for the SPAs (which send the session id in
`Authorization`), means steps 4 and 6 happened.

### 4.2 With MFA: two steps

Steps 2–7 move into one function, `camila_login_complete(array $row, array $opts)`,
**called in only one place for each path**. Between the first factor and that
call sits the second one:

```
credentials ok ──► MFA needed for this user? ──no──► camila_login_complete()
                         │ yes
                         ▼
          regenerate session id; store pending state; NO binding
                         │
         enrolled? ──no──► enrollment page (§4.3)
                         │ yes
                         ▼
              code page ──valid code──► camila_login_complete()
                         │ invalid
                         ▼
             counter++; 5 per pending, 10 per user (§4.4)
```

"MFA needed" = `CAMILA_MFA_ENABLED` and (user enrolled, or user's group in
`CAMILA_MFA_REQUIRED_GROUPS`).

**Pending state**, in the PHP session only:

```php
$_SESSION['camila_mfa_pending'] = [
    'user_id'   => 12,
    'username'  => 'mario',          // from the matched row, never from the request
    'lang'      => 'it',
    'remember'  => false,
    'redirect'  => 'cf_login.php?camila_next=oauth',  // already camila_safe_redirect_url()'d
    'created'   => 1796700000,       // expires after 300 s
    'attempts'  => 0,
    'csrf'      => '…',              // 32 hex characters, checked on every post
    'stage'     => 'verify',         // verify | enroll | enrolled (codes shown, §4.3)
    'enroll'    => null,             // encrypted secret during enrollment (§4.3)
];
```

While it exists the user is **not** logged in: `getUsernameFromSession()` is
empty, `users.session_id` is not set, the API refuses the session. A page that
requires login shows the code form instead of the password form (same
`login=1` mechanism, new form), so the second step works whatever page the
login started from.

The session id is regenerated when the pending state is created (the id that
carried the password must not carry the second step either), and again by
`camila_login_complete()`.

The code form posts `camila_mfa` (the stage it was drawn for),
`camila_mfa_code` and `camila_mfa_csrf`, bound to the pending state; a post
whose stage or token does not match is refused. **Annulla** clears the pending
state and shows the password form. HAWHAW allows one form per page and one
submit per form, so **Annulla** is a plain `<button name="camila_mfa_cancel">`
inside the code form. A message from the second step that sends the user back
to the password (expired, too many codes, lock) is shown above the password
form (`$_CAMILA['mfa_message']`, read by `login_nojs.php`).

### 4.3 Forced enrollment

A required user without MFA gets, after the password, the enrollment page
instead of the code page:

1. a fresh secret is generated and kept **only** in the pending state
   (`enroll.secret`, encrypted as in §5.2), not in the database;
2. the page shows the QR code, the base32 key and the field for the first code;
3. a valid code saves the secret (`enabled_at` set), generates the recovery
   codes and shows them **once**, with "I have saved them" before continuing;
4. then `camila_login_complete()`.

Closing the browser halfway leaves nothing behind: the next login starts
enrollment again with a new secret.

### 4.4 Limits

- **Per pending state:** 5 wrong codes → pending state discarded, back to the
  password. Re-entering the password is the cost of each new batch.
- **Per user:** `failed_count` in the MFA row, incremented on every wrong code
  from any session. At 10, the account is locked: `locked_until = now + 15 min
  × 2^lock_count` (15 min, 30, 60, … capped at 24 h) and `lock_count++`.
  During the lock the password step succeeds but the code page says the
  account is temporarily locked and accepts nothing (not even a correct code),
  so the counter cannot be bypassed by spreading attempts. A successful login
  resets `failed_count` and `lock_count`; so does an admin reset.
- **Per IP:** the existing `header_dos_threshold.php` keeps working; nothing
  new.

With `W = 1` three codes are valid at any moment, so each guess succeeds with
probability 3 / 10⁶. A fixed 15-minute lock would still allow ~350,000
guesses a year (about one expected success): hence the doubling. Once the cap
is reached an attacker who knows the password gets 10 guesses a day, about
1 % a year of continuous trying, and the repeated locks are visible in
`mfa status`. The real defence remains the password: MFA makes a leaked
password insufficient, not a weak one acceptable.

---

## 5. Data

### 5.1 Table `camila_mfa`

New AXMLS file `camila/tables/camila_mfa.xml` (prefix
`CAMILA_APPLICATION_PREFIX`), created at app reset for new installations and on
first use for existing ones (`MetaTables()` + `create_table(…, false)`, as
`CamilaOAuth::ensureTables()` does).

| Column | Type | Notes |
|---|---|---|
| `user_id` | I, KEY | `camila_users.id` |
| `secret_enc` | C 255 | `v1:` + base64(iv ‖ tag ‖ ciphertext), §5.2 |
| `enabled_at` | T | UTC |
| `last_step` | I | last accepted TOTP step (replay guard) |
| `failed_count` | I | default 0 |
| `locked_until` | T | UTC, null when not locked |
| `lock_count` | I | consecutive locks, for the doubling of §4.4; default 0 |
| `recovery` | X | JSON array of `password_hash()` values; a used code is removed |
| `last_used` | T | UTC |

**Why a table and not columns in `camila_users`:** the users table is read with
`SELECT *` in several places and is the subject of the user-management API and
of the admin SPA; a secret kept elsewhere cannot leak through any of them. It
also keeps the schema change additive (no `ALTER` on existing installations).
Like every framework table it is outside `CAMILA_TABLE_WORKP`, so the CRUD API
never reflects it.

Times in UTC (`gmdate`), as in the OAuth tables.

### 5.2 Encryption of the secret

The TOTP secret must be readable by the server (it computes codes), so it
cannot be hashed. It is encrypted so that a copy of the database alone (a
backup, the SQLite file of a field laptop) does not give the codes.

- AES-256-GCM via `openssl_encrypt` (`sodium` is not loaded in the bundled PHP).
- Key: 32 random bytes in `CAMILA_VAR_ROOTDIR/mfa.key`, created by
  `php cli.php mfa init` or on the first enrollment; file mode 0600 where the
  OS supports it. The var directory is already denied by the web server.
- Random 12-byte IV per encryption; 16-byte tag; **AAD = `user_id`**, so a row
  copied onto another user does not decrypt.
- Stored as `v1:` + base64(iv ‖ tag ‖ ciphertext); the version prefix allows a
  later key rotation.

**Losing the key file** means every enrolled user must enroll again (admin
reset, §7). Backups of the app must therefore include `mfa.key`, and the key
must **not** travel with database-only exports.

### 5.3 Recovery codes

- 10 codes, `xxxx-xxxx`, 8 characters from an alphabet without confusable
  pairs (`ACDEFGHJKLMNPQRTUWXY3479`, the one the segreteria-campo plugin uses
  for codes read aloud): about 36 bits each.
- Stored with `password_hash()`; shown once, at enrollment and on
  regeneration.
- Accepted in the same field as the TOTP code (hyphen and case ignored); a
  match removes that hash. Checking up to 10 hashes costs ~10 × bcrypt; only
  done when the input is not 6 digits, and subject to the same limits (§4.4).
- When 3 or fewer remain, the page after login says so and links to
  regeneration.

---

## 6. User pages

A new framework page, `cf_mfa.php` (view `camila/views/cf_mfa.inc.php`,
`login=1`, level 10 like `cf_changepwd.php`), linked from **Preferenze**
(`?camila_preferences=1`, `preferences.inc.php`) next to the password change,
only while MFA is on. Pages need a row in the pages tables: new apps get it from
`tables/camila_pages*.csv`, existing ones from `mfa init` / `mfa enable`
(`CamilaMfa::ensurePage()`, which adds only what is missing). Each app also
needs the three-line wrapper `app/<app>/cf_mfa.php`, like `cf_changepwd.php`.

| State | Shows | Actions |
|---|---|---|
| MFA off for the app | nothing (page says it is not active) | — |
| not enrolled | explanation | **Attiva** → QR + key + first code (as §4.3) |
| enrolled | enabled since, recovery codes left | **Rigenera codici di recupero**, **Disattiva** |

**Disattiva** and **Rigenera** require a current TOTP code (not a recovery
code): an unattended open session must not be enough to remove the factor.
**Disattiva** is not offered to users in a required group, and refused if
posted anyway. The code goes through `CamilaMfa::verify(…, allowRecovery: false)`,
so it counts toward the per-user lock and the replay guard like a login code.

Enrollment from the page keeps the secret in the session
(`$_SESSION['camila_mfa_setup']`, 10 minutes, bound to the user id) until the
first code confirms it, as in §4.3. All posts carry a per-session CSRF token
(`camila_mfa_page_csrf`). New recovery codes are shown in that response only;
**Fatto** reloads the page without them. A user who disables MFA keeps their
session (they just proved the factor); an admin reset closes it (§7).

**Low recovery codes.** When a recovery code is used at login the second step
does not finish at once: a stage `recovered` says how many are left (warning
style at `RECOVERY_LOW` = 3 or fewer, with a pointer to this page), and
**Continua** logs in. The page itself shows the same warning while the count is
that low. The code is already spent at that point, so a user who lets the
pending state expire there has used it.

Pages are built with the CHAW deck like the rest of the login, Italian labels
through `camila_get_translation()` (new keys `camila.mfa.*`).

The code page shows the **server time** (local and UTC): on an offline laptop
with a wrong clock every code fails, and the operator has to see why (§10).

---

## 7. Administration

| Where | What |
|---|---|
| `php cli.php mfa enable` | writes `define('CAMILA_MFA_ENABLED', true);` in the app config (replacing an existing `CAMILA_MFA_ENABLED` line, or adding one), creates the key file and the table if missing |
| `php cli.php mfa disable` | sets the line to `false`: nobody is asked for a code; enrollments and the key are kept, and `enable` restores them |
| `php cli.php mfa status [username]` | feature on/off, key file present, users enrolled, locks |
| `php cli.php mfa reset <username>` | deletes the user's MFA row (secret, recovery codes, lock); a required user enrolls again at next login |
| `php cli.php mfa init` | creates `mfa.key` and the table if missing; never overwrites the key |
| user-management API `POST /users/{username}/reset-mfa` | same as CLI reset, admin only (`specs/api/user-management/design.md`) |
| admin users SPA | column `MFA` (`has_mfa`, never the secret) and button **Reset MFA** with confirmation (`specs/admin-users/design.md`) |

**Writing the config.** `enable` / `disable` edit only the line that
defines `CAMILA_MFA_ENABLED` (matched as a whole `define('CAMILA_MFA_ENABLED', …)`,
not as a substring), write a temporary file and rename it over the original,
so a request never reads a half-written config. Without that line they append
one before a closing `?>`, or at the end. The config of the running process is
not reloaded: the change applies from the next request.

`set-config-var` is not used: it edits `var/1270014001.inc.php`, which after a
vardir rotation is not the active config (`var/` holds only the `config.php`
stub), and it matches names as substrings.

A reset also unbinds the user's session (`session_id = ''`): the API refuses
it from the next request (SPAs, MCP, everything that sends the session id in
`Authorization`), and since 2026-12-08 PHP pages too: `header.php` accepts the
username in the PHP session only while `users.session_id` equals the current
session id, otherwise it empties the session and shows the login form with
`camila.login.sessionclosed` (§12, decision 7). Admin password reset
(`POST /users/{username}/reset-password`) now clears `session_id` as well,
except when admins reset their own password.

Consequence, chosen knowingly: `users.session_id` holds one session per user,
so a second login of the same user from another browser now ends the first
one on PHP pages too, not only in the SPAs. An account shared between
workstations must become one account per workstation. Not applied in
anonymous-login mode (`CAMILA_ANON_LOGIN`), where the identity is a cookie.

Deleting a user through the API also deletes their MFA row.

---

## 8. Entry points

Every way into a Camila session, and what MFA does to it:

| Entry point | Today | With MFA |
|---|---|---|
| username + password (`camila_pwloginbox`) | full login | second step |
| challenge login (`CAMILA_CHALLENGE_LOGIN`, 3 characters of the password) | full login | second step |
| name + surname + password (`!CAMILA_USERNAME_LOGIN`) | full login | second step |
| `camila_login_token` (token in the URL) | **disabled 2026-12-09** (commented out in `header.php`: nothing used it, and a token in a URL leaks into logs and history). When it was active: full login, no password | **refused** for a user who needs MFA (the login fails as for a wrong token): the token is a single static factor and travels in URLs. §12 decision 2 |
| OpenID (`openid_mode`) | full login on the provider's word | second step (the provider's own MFA is unknown to Camila) |
| "remember session" cookie (`camila_session_cookie_name()`) | written at login, **never read** anywhere in the framework | no effect; noted so nobody wires it up later without the second factor |
| SPA requests (`Authorization: <session id>`) | valid after login | unchanged: the session exists only after the second step |
| OAuth MCP connector (`cf_api.php/oauth/authorize`) | goes through `cf_login.php` | inherits MFA, nothing to change; the pending OAuth request survives the extra step (both live in the session, which is regenerated with its data) |
| API key (`X-API-Key`, `?mcp=1`) | static token per user | **not covered**: a machine credential. Keep tokens for service users; documented in §11. Can be stored as hashes: [../token-hashing.md](../token-hashing.md) |
| `cli.php` | not reachable from the web (fixed 2026-12-07) | not covered (local shell) |

The rule for future code: **a session may only be created by
`camila_login_complete()`**. A grep for `putUsernameIntoSession(` outside it is
a review finding; the one other call, in `camila_mfa_begin()`, passes `''` and
so logs out.

---

## 9. Files

| File | Change |
|---|---|
| `camila/mfa.class.inc.php` (new) | `CamilaMfa`: TOTP, base32, encryption, recovery codes, table creation, limits |
| `camila/header.php` | `camila_login_complete()`; the branch to the second step; the code / enrollment form in place of the password form |
| `camila/login_mfa.php` (new) | pending state (`camila_mfa_needed/begin/pending/handle_post/finish`) and the CHAW form for the code and for enrollment |
| `camila/login_nojs.php` | shows `$_CAMILA['mfa_message']` above the password form |
| `camila/i18n.inc.php` | the cached dictionary is also rebuilt when `camila/lang/*` or the app's lang file changes (before, only plugin lang files counted, so new `camila.mfa.*` keys stayed blank) |
| `camila/views/cf_mfa.inc.php` (new) + `app/<app>/cf_mfa.php` | user page (§6) |
| `camila/tables/camila_pages.csv`, `camila_pages_lang.csv` | the page's rows, for new apps; existing apps: `CamilaMfa::ensurePage()` |
| `camila/preferences.inc.php` | link to the page while MFA is on |
| `camila/tables/camila_mfa.xml` (new) | schema |
| `camila/cli/CLI.php` | `mfa init / enable / disable / status / reset`; `init` and `enable` also register the page |
| `camila/api/cf_handlers.inc.php` | `POST /users/{username}/reset-mfa`; `has_mfa` in the list; MFA row deleted with the user |
| `camila/admin/app-users.js`, `dashboard_users.inc.php` | column and button; the module is now loaded with `?v=<filemtime>` |
| `camila/lang/*` | `camila.mfa.*` keys |

---

## 10. Clocks

TOTP needs the server's and the phone's clock to agree within the window.
Phones sync automatically; an offline field laptop may drift by minutes.

- The code page shows the server time, so a wrong clock is visible at once.
- `CAMILA_MFA_WINDOW` can be raised (max 4, ±2 minutes) on an installation
  known to drift; each step added widens the guessing window (§4.4).
- Recovery codes still work with a wrong clock.
- `mfa status` prints the server's UTC time for comparison.

---

## 11. Security checklist

- [ ] Secret: 160 random bits, encrypted at rest (AES-256-GCM, AAD user id), key outside the database.
- [ ] Codes compared with `hash_equals`; every window step computed.
- [ ] Replay: a step not greater than `last_step` is refused.
- [ ] Pending state: session only, 5 minutes, 5 attempts, CSRF token, session id regenerated before and after.
- [ ] Per-user lock after 10 failures, doubling up to 24 h, honoured even for a correct code.
- [ ] Recovery codes hashed, single use, shown once.
- [ ] Disabling or regenerating needs a current TOTP code.
- [ ] Only `camila_login_complete()` creates a session (§8).
- [ ] QR generated locally, never by an external service; page `Cache-Control: no-store`.
- [ ] No secret, code or recovery code in logs, URLs or error messages.
- [ ] API keys documented as outside MFA.

---

## 12. Open decisions

| # | Question | Proposal |
|---|---|---|
| 1 | Which groups are required? | `admin` (default of `CAMILA_MFA_REQUIRED_GROUPS`) |
| 2 | `camila_login_token` for users who need MFA | Moot since 2026-12-09: the whole login is disabled. It was **refused** (implemented in phase 2). Alternative: treat it as the first factor and ask the code after it |
| 3 | Trust this device for N days (skip the code on a known browser)? | **No** in the first version: it needs a second long-lived cookie with its own theft model. Field laptops are shared, which is the case where it hurts most |
| 4 | Window | ±1 step (`CAMILA_MFA_WINDOW = 1`) |
| 5 | Remove the "remember session" cookie, which is written but never read? | Yes, in a separate change: dead code that carries a session id |
| 6 | Where to show "MFA" in the menu | next to change password, in **Preferenze** (done) |
| 7 | Should PHP pages check `users.session_id` like the API, so that an admin reset (MFA or password) logs the user out everywhere? | **Yes, done 2026-12-08** (§7): check in `header.php`, message on the login form, `reset-password` clears the binding. It extends the one-session-per-user rule to PHP pages |
| 8 | `POST cf_api.php/login` (middleware `dbAuth`) checks the password, then generates a new API token, overwrites `users.token` and returns it. A user who needs MFA gets a working API credential from the password alone, and every call replaces the token an administrator had set (for example in `.mcp.json`). Refuse it for users who need MFA? | **Open, 2026-12-09.** Kept as it is for everyone for now: clients outside this repository may fetch their token this way. Proposal: refuse it for a user who needs MFA (the same rule as `camila_login_token`), which needs the app-database row of the user when `CAMILA_AUTH_DSN` points elsewhere. API keys stay outside MFA (§8); this is the one path that creates one from a password. With `CAMILA_AUTH_TOKEN_HASHING` the table keeps only the hash, but this response still carries the token in clear ([../token-hashing.md](../token-hashing.md) §2) |

---

## 13. Phases

1. **Core**: `CamilaMfa` (TOTP with RFC 6238 vectors, base32, encryption,
   recovery codes), table, `mfa init/enable/disable/status/reset`. Testable
   from the CLI. **Done 2026-12-08**, in `camila/mfa.class.inc.php`,
   `camila/tables/camila_mfa.xml`, `camila/cli/CLI.php`. Tested with a PHP
   script on a copy of the app: the six RFC 6238 SHA1 vectors; base32 (RFC
   4648 vectors, round trip, invalid input); window ±1 accepted, ±2 refused;
   replay and older steps refused; key file created once and never
   overwritten; decryption fails for another user id and for tampered data;
   recovery codes (format, normalisation, single use, regeneration); the
   confirming code cannot be reused to log in; 10 failures lock for 15 min,
   the next lock 30 min, a correct code is refused during the lock, a success
   resets both counters; a missing key gives `key_error`, never a pass. The
   QR SVG is identical, cell by cell, to the library's own HTML rendering.
   CLI: `enable` adds the line once and `disable` flips it, rest of the config
   byte-identical; `init` keeps an existing key; `status` and `reset` per user.

   Implementation notes: the QR is drawn as an inline SVG from `lib/qrcode`'s
   matrix (read through a bound closure, since the library keeps it private),
   because its PNG renderer either writes a file or calls `header()`. The key
   file is created with `link()` from a temp file, so two concurrent `init`s
   cannot replace each other's key. A successful code is recorded with
   `UPDATE … WHERE last_step < ?` and a recovery code with a compare-and-swap
   on the stored list: of two concurrent uses, one wins.
2. **Login**: `camila_login_complete()` refactor (no behaviour change, tested
   first on its own), then pending state, code page, forced enrollment,
   limits, entry-point rules of §8. **Done 2026-12-08**, in
   `camila/header.php`, `camila/login_mfa.php`, `camila/login_nojs.php`,
   `camila/lang/{it,en}.lang.php` and `camila/i18n.inc.php`. Tested with
   php-cgi on a copy of the app: feature off → login unchanged, also for an
   enrolled user; required user → enrollment page (QR, key, server time), wrong
   code and bad CSRF refused, valid code → recovery codes shown once, not
   logged in until **continua**, then redirect to the original
   `camila_redirect`; next login → code page; same code again refused
   (replay); recovery code accepted lowercase and without hyphen, then refused;
   **Annulla** → password form; 5 wrong codes → password form with the
   message; 10 across sessions → lock, warning on the code page, correct code
   refused; pending state not logged in (pages show the code form, the API
   answers 1012) and expired after 5 minutes; `camila_login_token` refused for
   the required user, unchanged for the optional one; optional user not
   enrolled → normal login; OAuth connect (authorize → login → code → consent
   → token); `mfa reset` → next login enrolls again.

   Implementation notes: `camila_login_complete()` is the old block moved
   verbatim, with the request values it read (`remembersession`, `lang`,
   `camila_redirect`, the username) passed in `$opts`, so the second step can
   replay them from the pending state. The redirect is sanitized once, when
   the pending state is created. The code form posts to the page it is on;
   the original destination travels in the pending state, which is how the
   OAuth `cf_login.php?camila_next=oauth` resume survives the extra step.
   Deferred to phase 3: a notice when few recovery codes are left.
3. **User page** `cf_mfa.php` and **admin**: API reset, SPA column and button.
   **Done 2026-12-08**. Tested with php-cgi on a copy of the app: `mfa enable`
   registers the page once (run twice, no duplicates); optional user: intro →
   **Attiva** → QR and key → wrong code, bad CSRF refused → right code →
   recovery codes once → page shows date, codes left, **Rigenera** and
   **Disattiva**; disabling with a recovery code refused (and counted);
   **Rigenera** with a TOTP code replaces all codes, the old ones stop working;
   an older step is refused (replay); **Disattiva** with a TOTP code removes
   the row, the session stays, the next login asks no code; cancelling a setup
   leaves nothing. Required user: no **Disattiva**, a forged post refused.
   Preferences show the link. Login with a recovery code → `recovered` stage
   ("ne restano 9"), not logged in until **Continua**, then the original
   redirect; at 3 left the warning, also on the page. API: `has_mfa` per user;
   `reset-mfa` 403 for a non-admin, 404 for an unknown user, removes the row
   and makes the API refuse the reset user's session (1012); deleting a user
   removes their MFA row. Not tested in a browser; the SPA was checked for
   syntax only.
4. Later, HTTPS servers only: **passkeys (WebAuthn)** as an alternative second
   factor. Needs CBOR parsing and COSE → PEM key conversion for
   `openssl_verify`; no attestation verification (`attestation: "none"`),
   which keeps it to a few hundred lines.

### Test plan

- RFC 6238 SHA1 vectors (6-digit truncation) at T = 59, 1111111109,
  1111111111, 1234567890, 2000000000, 20000000000.
- Base32 round trip; secret decrypts only with the right key and user id.
- Feature off → login exactly as today, for every entry point.
- Required user, not enrolled → enrollment; abandoning it leaves no row.
- Enrolled user: wrong code ×5 → back to password; ×10 across sessions →
  locked, correct code refused until `locked_until`; the next lock lasts twice
  as long; a successful login resets both counters.
- Same code twice → second refused (replay); code of step `now-2` refused.
- Clock skew ±30 s accepted, ±90 s refused with `W = 1`.
- Recovery code accepted once, then refused; hyphen and case ignored.
- Pending state: not logged in (pages, `getUsernameFromSession()`, API all
  refuse); expires after 5 minutes; CSRF mismatch refused.
- `camila_login_token` for a required user → refused; for others unchanged.
- OAuth connect with an MFA user: login → code → consent → token.
- Admin reset → row gone, session unbound, next login enrolls again.
- Missing `mfa.key` with enrolled users → clear error, no login bypass.
