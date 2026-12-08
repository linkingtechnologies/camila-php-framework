# MCP Server — OAuth 2.1 authorization (built-in)

Status: **implemented** in this installation (phases 1-3, 2026-12-07/08), tested
with php-cgi; not yet tested with a real Claude client (phase 5), not yet in the
framework repository. Written 2026-12-07.

Lets a Camila app expose its MCP server to Claude (claude.ai, Claude Desktop,
Claude mobile, Claude Code) as a *custom connector* with OAuth sign-in: the
operator clicks **Connect** in Claude, signs in with their own Camila account,
approves, and from then on every MCP tool call runs as that Camila user.

Camila is both the **resource server** (the MCP endpoint) and the
**authorization server** (it issues the tokens). No external identity provider.

Current MCP behaviour (static `X-API-Key`) is described in [../design.md](../design.md)
and stays available for local use.

---

## 1. Goals and non-goals

Goals

- Claude can connect to `https://<host>/app/<app>/cf_api.php/mcp` with OAuth,
  following the MCP authorization specification (2025-06-18 / 2025-11-25 /
  2026-07-28) as Claude implements it.
- The identity behind a token is a row of `<app>_camila_users`: groups, levels,
  audit fields (`created_by`, `last_upd_by`) work as for the web UI.
- Per-user consent, per-user revocation, short-lived access tokens.
- **Off by default.** An installation that does not configure it behaves exactly
  as today. Field laptops (local nginx, port 80, often offline) never enable it.

Non-goals

- OAuth for the REST API or the SPAs (they keep the session cookie).
- Logging into Camila with an external provider (OIDC "Sign in with…").
- Client-credentials / machine-to-machine grants (Claude does not use them).
- JWT access tokens (see §9, *Why opaque tokens*).

---

## 2. External requirements (what Claude expects)

Sources: MCP authorization spec (modelcontextprotocol.io, latest = 2026-07-28)
and Claude's connector documentation (claude.com/docs/connectors/building/authentication).

| Requirement | Source |
|---|---|
| Server reachable **from Anthropic's cloud** over the public internet, HTTPS on port **443** (no other ports). Egress range `160.79.104.0/21`. | Claude |
| Unauthenticated MCP request → **HTTP 401** with `WWW-Authenticate: Bearer resource_metadata="<url>"`. A 200 carrying that header is ignored. | MCP + Claude |
| Protected Resource Metadata (RFC 9728) whose `resource` equals the MCP URL **exactly**; `authorization_servers[0]` is the issuer. | MCP + Claude |
| Authorization server metadata (RFC 8414) at the well-known URL derived from the issuer; `code_challenge_methods_supported` must contain `S256` or the client refuses. | MCP |
| Authorization code grant with **PKCE S256**; `state`; `iss` in the authorization response (RFC 9207) recommended. | MCP + Claude |
| `resource` parameter (RFC 8707) on authorize and token requests; the server only accepts tokens whose audience is itself. | MCP |
| Token endpoint accepts `application/x-www-form-urlencoded`; answers within 10 s (30 s for refresh). | Claude |
| **Refresh tokens**, rotated on every use for public clients; dead refresh token → `invalid_grant`. Claude refreshes on 401 and up to 5 min before expiry. | MCP + Claude |
| Client registration: **CIMD** (Client ID Metadata Document) preferred; Claude uses it only if AS metadata has `client_id_metadata_document_supported: true` **and** `none` in `token_endpoint_auth_methods_supported`. Otherwise **DCR** (RFC 7591, `/register`, JSON). | MCP + Claude |
| Redirect URIs: `https://claude.ai/api/mcp/auth_callback` (all hosted Claude apps); Claude Code uses `http://localhost:<port>/callback` / `http://127.0.0.1:<port>/callback` with an arbitrary port. | Claude |
| Tokens only in the `Authorization: Bearer` header, never in the query string; no token passthrough. | MCP |

---

## 3. Configuration

All in the app's `var-*/1270014001.inc.php` (or equivalent). Nothing defined →
feature off: `/mcp` and `/oauth/*` return 404 and no discovery file exists.

```php
// Public, canonical URL of the MCP endpoint. Enables the feature.
// Must be https (http only for localhost / 127.0.0.1 / [::1], for local tests
// with Claude Code), lowercase scheme/host, no query, no fragment, no trailing
// slash, ending in /cf_api.php/mcp. Otherwise the feature stays off.
define('CAMILA_MCP_OAUTH_RESOURCE', 'https://example.org/app/segreteriacampo/cf_api.php/mcp');

// Groups allowed to authorize a client (comma separated). Default: admin group only.
define('CAMILA_MCP_OAUTH_GROUPS', 'admin');

// Optional. Default: CIMD on, DCR on (DCR is still Claude's fallback).
define('CAMILA_MCP_OAUTH_DCR', true);

// Optional lifetimes, seconds.
define('CAMILA_MCP_OAUTH_ACCESS_TTL', 3600);        // 1 h
define('CAMILA_MCP_OAUTH_REFRESH_TTL', 30*24*3600); // 30 days, sliding
```

**Why an explicit URL and not one derived from the request:** the `resource`
must match byte for byte what Claude was given, and deriving it from `Host` /
`X-Forwarded-*` would let a forged header change the audience.

The **issuer** is the app's base URL, derived from the resource by removing
`/cf_api.php/mcp`: `https://example.org/app/segreteriacampo`. Its discovery
document lives inside the app folder (§4.1), so each app is enabled or disabled
on its own and nothing is written outside the app.

The feature is on only when **both** hold: the constant is defined, and the
discovery file exists (it is generated by the CLI, §4.1). Every `/mcp` and
`/oauth/*` request checks both (one `is_file()`), so removing the file turns the
app off at once, and tokens already issued stop working with it; they are not
deleted, and work again if the file is put back before they expire.

---

## 4. URLs

With `R = https://example.org/app/segreteriacampo/cf_api.php`:

| URL | Method | Auth | Purpose |
|---|---|---|---|
| `R/mcp` | POST | Bearer | MCP Streamable HTTP endpoint (JSON-RPC) |
| `R/mcp` | GET, DELETE | — | `405 Method Not Allowed` (no server-initiated stream, no session) |
| `R/oauth/protected-resource` | GET | public | RFC 9728 metadata (target of `resource_metadata`) |
| `R/oauth/metadata` | GET | public | AS metadata, same content as the discovery file (§4.1); source for the CLI and for tests |
| `R/oauth/jwks` | GET | public | `{"keys":[]}`: OIDC requires `jwks_uri`, nothing is signed (§4.1) |
| `R/oauth/authorize` | GET | Camila session | consent page (after login) |
| `R/oauth/authorize` | POST | Camila session + CSRF | user approves / denies |
| `R/oauth/token` | POST | public (PKCE / refresh) | code → tokens, refresh → tokens |
| `R/oauth/register` | POST | public | DCR (if enabled) |
| `R/oauth/revoke` | POST | public (token proves itself) | RFC 7009 revocation |

The existing `location ~ /app/(?<var1>.*)/cf_api.php/` already routes
`cf_api.php/<anything>` to `cf_api.php`: none of these needs a rewrite.

The legacy `cf_api.php?mcp=1` + `X-API-Key` entry point stays as it is.

### 4.1 Discovery document in the app folder

**No web server rewrite, nothing at the host root.** The two documents a client
looks for are reached like this:

| Document | How the client finds it | Where it is |
|---|---|---|
| Protected resource metadata | the `resource_metadata` URL in the 401 challenge (§8.1) | `R/oauth/protected-resource`, dynamic |
| Authorization server metadata | built from the issuer (below) | `app/<app>/.well-known/openid-configuration`, **static file** |

The resource metadata is never looked up at `/.well-known/oauth-protected-resource/…`:
that is only the fallback for a challenge **without** `resource_metadata`, and
ours always carries it.

For an issuer with a path, MCP clients try in order (MCP authorization spec,
§Authorization Server Metadata Discovery):

1. `https://example.org/.well-known/oauth-authorization-server/app/segreteriacampo` → 404
2. `https://example.org/.well-known/openid-configuration/app/segreteriacampo` → 404
3. `https://example.org/app/segreteriacampo/.well-known/openid-configuration` → **the file**

The first two answer 404 and the client moves on: one wasted request per
connection, never per tool call.

**Why a file and not a route.** The third URL is outside `cf_api.php`, so only a
rewrite could hand it to PHP. A static file needs none, lives in the app folder
(copied, deployed and deleted with the app), and its presence is the per-app
switch (§3).

**The file is generated, not written by hand**, by a new app CLI command:

```
php cli.php mcp-oauth enable            # creates the tables, writes .well-known/openid-configuration (+ .htaccess)
php cli.php mcp-oauth disable           # removes both files
php cli.php mcp-oauth status            # constant, file, file up to date, tables, enabled
php cli.php mcp-oauth revoke <username> # revokes every grant (and token) of that user
```

`enable` refuses if `CAMILA_MCP_OAUTH_RESOURCE` is not defined or not valid
(§3: https, or http on a loopback host). Changing the constant means running
`enable` again; `status` reports a stale file. The write is atomic (temp file +
rename) so a half-written file is never served. The file content is
`CamilaOAuth::discoveryDocument()`, the same array `R/oauth/metadata` serves,
pretty-printed. Implemented in `camila/cli/CLI.php`, `mcpOAuth()`.

**Content.** RFC 8414 fields plus the ones OpenID Connect Discovery makes
mandatory, because the URL says `openid-configuration` and a strict client may
validate it as OIDC:

```json
{
  "issuer": "https://example.org/app/segreteriacampo",
  "authorization_endpoint": "https://example.org/app/segreteriacampo/cf_api.php/oauth/authorize",
  "token_endpoint": "https://example.org/app/segreteriacampo/cf_api.php/oauth/token",
  "registration_endpoint": "https://example.org/app/segreteriacampo/cf_api.php/oauth/register",
  "revocation_endpoint": "https://example.org/app/segreteriacampo/cf_api.php/oauth/revoke",
  "jwks_uri": "https://example.org/app/segreteriacampo/cf_api.php/oauth/jwks",
  "scopes_supported": ["mcp:read", "mcp:write"],
  "response_types_supported": ["code"],
  "grant_types_supported": ["authorization_code", "refresh_token"],
  "code_challenge_methods_supported": ["S256"],
  "token_endpoint_auth_methods_supported": ["none"],
  "revocation_endpoint_auth_methods_supported": ["none"],
  "client_id_metadata_document_supported": true,
  "authorization_response_iss_parameter_supported": true,
  "subject_types_supported": ["public"],
  "id_token_signing_alg_values_supported": ["RS256"]
}
```

- `registration_endpoint` is omitted when `CAMILA_MCP_OAUTH_DCR` is false.
- With DCR on, both `…_auth_methods_supported` lists are
  `["none", "client_secret_post", "client_secret_basic"]` (a DCR client may ask
  for a secret); with DCR off, `["none"]`. `none` is always present, which is
  what Claude needs to use CIMD.
- `issuer` equals the URL prefix before `/.well-known/openid-configuration`, as
  OIDC Discovery §4.3 requires.
- The last two fields and `jwks_uri` exist only to satisfy OIDC's required list.
  No ID token is ever issued and `openid` is **not** in `scopes_supported`; a
  request asking for it gets `invalid_scope`.

**Content type.** The file has no extension. nginx serves it with the
`default_type` (`application/octet-stream` in the stock config); Apache with its
default, often `text/plain`. Clients are expected to parse the body regardless
(they call `fetch().json()`), but this is **to be verified with Claude** (§11).
If a client rejects it, the fix is configuration, still not a rewrite:

```nginx
# nginx, inside the server block
location ~ ^/app/[^/]+/\.well-known/openid-configuration$ {
    default_type application/json;
}
```

```apache
# Apache: app/<app>/.well-known/.htaccess, written by `mcp-oauth enable`
<Files "openid-configuration">
    ForceType application/json
</Files>
```

The Apache file stays inside the app, which keeps the per-app property. The
nginx block is global but harmless for apps without the file (404 as before).

**Rejected variant:** a `.well-known/openid-configuration/index.php` directory.
It avoids the content-type issue, but the server answers the extensionless URL
with a 301 to the trailing-slash form, and behind a TLS-terminating proxy that
redirect can come back as `http://`; some clients also refuse redirects during
discovery.

**Server rules to keep.** The local nginx denies dotfiles except `.well-known`,
and denies `/app/<app>/var…/`: neither blocks this path. A remote server with a
blanket dotfile deny must allow `.well-known` under `/app/<app>/`.

---

## 5. Flows

### 5.1 Discovery and connection (Claude side, for reference)

```
Claude ──POST R/mcp (no token)──────────────▶ 401  WWW-Authenticate: Bearer
                                                   resource_metadata="R/oauth/protected-resource",
                                                   scope="mcp:read mcp:write"
Claude ──GET R/oauth/protected-resource─────▶ { resource: R/mcp, authorization_servers: [I], … }
                                              (I = issuer = https://example.org/app/<app>)
Claude ──GET /.well-known/oauth-authorization-server/app/<app> ─▶ 404
Claude ──GET /.well-known/openid-configuration/app/<app> ──────▶ 404
Claude ──GET I/.well-known/openid-configuration ───────────────▶ AS metadata (static file, §4.1)
Claude   (CIMD: client_id = Claude's metadata URL;  or DCR: POST R/oauth/register)
Browser ─GET R/oauth/authorize?response_type=code&client_id=…&redirect_uri=…
            &code_challenge=…&code_challenge_method=S256&state=…&scope=…&resource=R/mcp
```

### 5.2 Authorize (GET) — server steps

1. Feature off → 404.
2. `client_id` resolves (§6) and `redirect_uri` passes the policy and matches
   one of the client's registered URIs (§6.3; omitted only if the client has
   exactly one). On failure an **error page** (400), never a redirect.
3. From here, errors go back to `redirect_uri` as
   `?error=…&error_description=…&state=…&iss=<issuer>`:
   `response_type=code` (else `unsupported_response_type`);
   `code_challenge_method=S256` and `code_challenge` is 43–128 chars of
   `[A-Za-z0-9-._~]` (else `invalid_request`); `resource`, if sent, equals
   `CAMILA_MCP_OAUTH_RESOURCE` (else `invalid_target`);
   `scope` ⊆ `{mcp:read, mcp:write}` (empty → `mcp:read`; else `invalid_scope`).
4. Store the validated request in `$_SESSION['camila_oauth_pending']`
   (one pending request per browser session, with a 10-minute expiry).
5. No Camila session → 302 to `<app>/cf_login.php?camila_next=oauth`. The login
   form sends the user back to that same URL, and `views/cf_login.inc.php`, seeing
   `camila_next=oauth`, forwards to the fixed `cf_api.php/oauth/authorize?resume=1`,
   which reloads the pending request from the session. Nothing about the request
   travels in the URL. The pending request survives the session id change at
   login (`session_regenerate_id` keeps the data).
   "Logged in" is stricter than for web pages: the session username must exist,
   and the user's `session_id` column must equal `session_id()` with
   `session_end` in the future, as the API requires (a second login elsewhere
   ends it).
6. Logged in, but the user's group is not in `CAMILA_MCP_OAUTH_GROUPS` → error
   page "Utente non abilitato".
7. Show the **consent page**: client name, **redirect host** (mandatory per spec,
   e.g. `claude.ai` or `localhost`), requested scopes in plain words, the Camila
   user being authorized, buttons **Consenti** / **Nega**, hidden CSRF token
   bound to the session.

### 5.3 Authorize (POST)

1. CSRF token matches (`hash_equals`); pending request present and not
   expired; same user, still allowed. Otherwise an error page; the pending
   request is kept (a forged POST cannot cancel it).
2. The pending request is cleared before acting: reloading the POST gets the
   error page, not a second code.
3. **Nega** → redirect `redirect_uri?error=access_denied&state=…&iss=…`.
4. **Consenti** → grant scope is `mcp:read`, plus `mcp:write` only if the client
   asked for it **and** the user ticked the checkbox (§11 decision 7). Create a
   `grant` row (user, client, scope, resource), an authorization code (§7),
   redirect `redirect_uri?code=…&state=…&iss=<issuer>`.

The consent and error pages (`cf_oauth_consent.inc.php`) are standalone HTML
with Bulma from `<root>/lib/bulma`, every value escaped, and
`X-Frame-Options: DENY`, `frame-ancestors 'none'`, `Cache-Control: no-store`,
`Referrer-Policy: no-referrer`.

### 5.4 Token endpoint

`POST R/oauth/token`, form-encoded. Public clients authenticate with PKCE only
(`token_endpoint_auth_method=none`); DCR clients that asked for a secret use
`client_secret_post` / `client_secret_basic`.

`grant_type=authorization_code`

1. Look up `sha256(code)`; it exists, is unused, not expired (60 s).
2. `client_id`, `redirect_uri`, `resource` (if sent) equal those stored with the code.
3. `BASE64URL(SHA256(code_verifier)) === code_challenge` (`hash_equals`).
4. Mark the code used **before** issuing tokens. A second use of the same code
   revokes every token of that grant (RFC 6749 §4.1.2).
5. Issue access + refresh token (§7). Response:
   `{ access_token, token_type: "Bearer", expires_in, refresh_token, scope }`,
   `Cache-Control: no-store`.

`grant_type=refresh_token`

1. Look up `sha256(refresh_token)`; kind `refresh`, not expired, grant not revoked.
2. Same `client_id`; requested `scope` ⊆ grant scope.
3. **Rotation:** if the token was already rotated (has `replaced_by`) → it is a
   replay: revoke the whole grant, answer `invalid_grant`.
   Otherwise issue a new pair, set `replaced_by` on the old refresh token,
   revoke the old access token.
4. Grant user no longer exists, or no longer in an allowed group → revoke grant,
   `invalid_grant`.

Errors use RFC 6749 §5.2 JSON (`invalid_request`, `invalid_client`,
`invalid_grant`, `unsupported_grant_type`, `invalid_scope`, `invalid_target`),
status 400/401; 429 `slow_down` when rate-limited (§10).

As implemented:

- Client authentication: Basic header (credentials form-urldecoded) or
  `client_id` / `client_secret` in the form. A client is accepted only with the
  method it registered: a public client must send no secret, a
  `client_secret_basic` client must use Basic. Failure → 401 `invalid_client`.
- "Mark used" and "set `replaced_by`" are conditional updates
  (`… WHERE used_at IS NULL` / `… WHERE replaced_by IS NULL`) checked with
  `Affected_Rows()`: of two concurrent uses, the loser revokes the grant.
- A refresh revokes **every** live access token of the grant, not only the
  last one. The new refresh token gets a fresh `CAMILA_MCP_OAUTH_REFRESH_TTL`
  (sliding expiry).
- The user is checked at every exchange (code and refresh): gone or no longer
  allowed → grant revoked, `invalid_grant`.
- Not enforced: the `grant_types` a DCR client registered. A client that
  registered only `authorization_code` can still refresh (Claude registers both).

### 5.6 Revocation (RFC 7009)

`POST R/oauth/revoke`, form `token=…`. Always 200 with `{}`, whether the token
exists or not. An access token revokes only itself; a refresh token (or a code)
revokes its whole grant. If a `client_id` is sent (form or Basic) and differs
from the token's client, nothing is revoked. No client authentication is
required: whoever holds a token may end it. Rate-limited with `/oauth/token`.

`php cli.php mcp-oauth revoke <username>` revokes every grant of a user from
the server side (§11 decision 3).

### 5.5 MCP request with a token

1. `Authorization: Bearer <t>` missing or malformed → 401 + `WWW-Authenticate`
   (§8). **Applies to every method, `initialize` and `tools/list` included**:
   today those are unauthenticated, but Claude only starts OAuth on a 401.
2. Look up `sha256(t)`: kind `access`, not expired, not revoked, grant not
   revoked, `resource === CAMILA_MCP_OAUTH_RESOURCE` (audience check). Any
   failure → 401 `error="invalid_token"`.
3. Load the user by `user_id`; gone → 401.
4. `tools/call` of a writing tool without `mcp:write` → **403**
   `error="insufficient_scope", scope="mcp:read mcp:write"`.
5. Run the tool as that user (§8.2). Update `grant.last_used` (at most once a minute).

---

## 6. Clients

### 6.1 CIMD (Client ID Metadata Document)

`client_id` is an `https` URL. On first use (and when the cache expires):

- The URL: `https`, port 443 (or none), a path other than `/`, no user info,
  no fragment.
- Fetch with cURL: `https` only, port 443, **no redirects**, 5 s timeout,
  max 64 KB. **Every** address of the host (A from `gethostbynamel`, AAAA from
  `dns_get_record`) must be public (`FILTER_FLAG_NO_PRIV_RANGE |
  FILTER_FLAG_NO_RES_RANGE`); the first is pinned with `CURLOPT_RESOLVE`, so a
  DNS answer that changes between check and connect is not used (SSRF guard, §10).
- Windows PHP builds ship no CA bundle: when `curl.cainfo` is not set, the
  fetch uses the system store (`CURLSSLOPT_NATIVE_CA`).
- JSON with `client_id` **identical** to the URL and `redirect_uris` (non-empty
  array); `token_endpoint_auth_method` absent or `none` (a public document
  cannot carry a secret). Redirect URIs that fail §6.3 are dropped; none left →
  reject. `client_name` defaults to the host.
- Not tested against a real document yet (phase 5): only the refusals
  (private address, `localhost`, other port) were tested.
- Cache in `camila_oauth_clients` (`type=cimd`) honouring `Cache-Control`
  max-age, clamped to [1 h, 24 h].

### 6.2 DCR (Dynamic Client Registration, RFC 7591)

`POST R/oauth/register`, JSON. Accept only `redirect_uris` that pass §6.3,
`grant_types ⊆ {authorization_code, refresh_token}`, `response_types = [code]`,
`token_endpoint_auth_method ∈ {none, client_secret_post, client_secret_basic}`.
Return `client_id` (random, 32 bytes base64url) and, if requested, a
`client_secret` (stored hashed). Rate-limited (§10). Rows unused for 30 days are
purged.

### 6.3 Redirect URI policy

A redirect URI is accepted only if it is **one of**:

- `https://claude.ai/api/mcp/auth_callback` (exact match);
- a loopback URI: scheme `http`, host `localhost` or `127.0.0.1`, any port, any
  path (Claude Code; RFC 8252 §7.3 — the port is ignored when comparing);
- an extra exact URI listed in an optional `CAMILA_MCP_OAUTH_EXTRA_REDIRECTS`.

Anything else is refused at registration and at authorize time, even if a CIMD
document lists it. This is narrower than the spec allows on purpose: the only
expected client is Claude.

---

## 7. Tokens

| Artifact | Format | Lifetime | Stored as |
|---|---|---|---|
| authorization code | 32 random bytes, base64url, no prefix | 60 s, single use | `sha256` hex |
| access token | 32 random bytes, base64url, prefix `cmat_` | `CAMILA_MCP_OAUTH_ACCESS_TTL` (1 h) | `sha256` hex |
| refresh token | 32 random bytes, base64url, prefix `cmrt_` | `CAMILA_MCP_OAUTH_REFRESH_TTL` (30 d), renewed at each rotation | `sha256` hex |
| DCR client secret | 32 random bytes, base64url | until the client is purged | `password_hash` |

Generated with `random_bytes()`. Compared via the hash lookup plus `hash_equals`
on the hash. Never logged; error logs show only the first 8 characters.

All OAuth timestamps (`created`, `expires_at`, `last_used`, `revoked_at`, …) are
stored as `Y-m-d H:i:s` **in UTC** (`CamilaOAuth::now()` / `parseTime()`), not in
the app's timezone: a change of `date_default_timezone` or a server in another
zone cannot shift expiry times. Found in testing: a token minted in UTC and read
as Europe/Rome looked expired by one hour.

### 7.1 Tables

New AXMLS files in `camila/tables/` (prefix `CAMILA_APPLICATION_PREFIX`).
Columns sketched; `type` uses AXMLS letters as in the existing XML files.

`camila_oauth_clients`

| Column | Type | Notes |
|---|---|---|
| `id` | C 64, KEY | `sha256(client_id)` hex: a 500-char key does not fit a MySQL utf8 index |
| `client_id` | C 500 | CIMD URL or DCR id |
| `type` | C 10 | `cimd` / `dcr` |
| `client_name` | C 200 | |
| `redirect_uris` | X | JSON array |
| `auth_method` | C 30 | `none`, `client_secret_post`, `client_secret_basic` |
| `secret_hash` | C 255 | DCR only |
| `fetched_at`, `expires_at`, `created`, `last_used` | T | |

`camila_oauth_grants`

| Column | Type | Notes |
|---|---|---|
| `id` | C 36, KEY | UUID |
| `user_id` | I | `<app>_camila_users.id` |
| `client_id` | C 500 | |
| `scope` | C 100 | space separated |
| `resource` | C 500 | |
| `created`, `last_used`, `revoked_at` | T | |

`camila_oauth_tokens`

| Column | Type | Notes |
|---|---|---|
| `token_hash` | C 64, KEY | sha256 hex |
| `kind` | C 10 | `code`, `access`, `refresh` |
| `grant_id` | C 36 | |
| `client_id` | C 500 | |
| `redirect_uri` | C 500 | codes only |
| `code_challenge` | C 128 | codes only |
| `scope`, `resource` | C | copied from the grant |
| `created`, `expires_at`, `used_at`, `revoked_at` | T | |
| `replaced_by` | C 64 | refresh rotation |

Index `camila_oauth_tokens_grant` on `grant_id` (revoking a grant revokes its tokens).

**Creation (implemented):** new installations get the tables from
`camila/tables/` at app reset, like every other framework table. Existing ones
get them on first use: `CamilaOAuth::ensureTables()` runs once per request, only
on `/mcp` and `/oauth/*` with a well-formed token, lists the tables with
`MetaTables()` and calls `create_table()` **without** drop for any that is
missing. No reflection cache: the check costs one `sqlite_master` /
`information_schema` query on the OAuth paths only.

**Hidden from the CRUD API without any change:** the API reflects only tables
whose name starts with `CAMILA_TABLE_WORKP` (`<prefix>worktable`,
`GenericReflection::getTables`), so `<prefix>camila_oauth_*` never appear in
`/records`, `/columns`, `/openapi` or `/tables`, for any user. The
`tableHandler` and `getTables()` exclusions first planned here are not needed.

Expired rows are purged opportunistically (1 request in 100 on `/oauth/token`).

---

## 8. Resource server (MCP endpoint)

### 8.1 Challenge responses

```
HTTP/1.1 401 Unauthorized
WWW-Authenticate: Bearer resource_metadata="https://example.org/app/segreteriacampo/cf_api.php/oauth/protected-resource", scope="mcp:read mcp:write"

HTTP/1.1 401 Unauthorized
WWW-Authenticate: Bearer error="invalid_token", resource_metadata="…"

HTTP/1.1 403 Forbidden
WWW-Authenticate: Bearer error="insufficient_scope", scope="mcp:read mcp:write", resource_metadata="…"
```

Body: a JSON-RPC error object is acceptable but not required; the status and
header are what Claude reads. Implemented body:
`{"jsonrpc":"2.0","id":<request id or null>,"error":{"code":-32001,"message":"…"}}`.

**PHP pitfall:** `header('WWW-Authenticate: …')` makes PHP switch the response
to 401 by itself. `CamilaOAuth::sendJson()` therefore sets the status code
**after** the headers; otherwise the 403 of `insufficient_scope` goes out as 401
(seen in testing).

### 8.2 Running tools as the token's user

Today `CamilaMcpHandler::apiCall()` builds a synthetic request carrying
`X-API-Key`, and `ApiKeyDbAuthMiddleware` resolves the user from it. With
OAuth there is no `X-API-Key`, and the bearer token must **not** be accepted by
the REST API (it is issued for the MCP resource only).

Mechanism: after §5.5 succeeds, the handler sets a **process-local principal**
(e.g. `CamilaMcpPrincipal::set($userId)`, a static property — never anything
read from the HTTP request). `ApiKeyDbAuthMiddleware` checks it first: if set,
load that user and fill `$_CAMILA` exactly as the `X-API-Key` path does, skip
header handling. The principal is cleared after each tool call. External
requests cannot set it, because it exists only inside the PHP process that has
already validated the token.

As implemented (`api.include.php`, `ApiKeyDbAuthMiddleware::process`): when
`CamilaMcpPrincipal` is loaded and set, the lookup column becomes `id`, the key
the principal, and any `Authorization` / `X-API-Key` header is ignored; the
external-auth branch (`CAMILA_AUTH_DSN`) is skipped because the id belongs to
the app's own users table. The rest is the `X-API-Key` path unchanged: same
`$_CAMILA['user_group']` / `adm_user_group`, so authorization rules and the
admin-only `_sys` / `_replica` apply to the token's user. A bearer token sent to
the REST API is not accepted (the `Authorization` header there means a browser
session, and the token is not a session id): `1011`.

Two constraints found while implementing:

- **One API call per MCP request.** The CRUD router consumes its middlewares
  (`SimpleRouter::handle()` shifts them off the list), so an `Api` instance
  authenticates only its **first** request; a second `handle()` on it would run
  with no authentication and no authorization. One `tools/call` per HTTP
  request keeps that true (JSON-RPC batches are not supported), and
  `CamilaMcpHandler::apiCall()` throws on a second call instead of running it.
  This holds for the legacy `?mcp=1` path too.
- **SQLite read locks.** Token validation reads through ADOdb (`$_CAMILA['db']`),
  the tool then writes through the CRUD API's own PDO connection. The ADOdb
  `sqlite3` driver neither finalizes a result on `Close()` nor drops the
  connection's reference to it, so the read lock outlived the read and the
  write failed with `database is locked`. `CamilaOAuth::fetchRow()` finalizes
  the `SQLite3Result` and clears `$db->_queryID` after each read.

### 8.3 Scopes → tools

| Scope | Tools |
|---|---|
| `mcp:read` | `app_status`, `list_tables`, `describe_table`, `list_records`, `get_record` |
| `mcp:write` (implies `mcp:read`) | `create_record`, `update_record`, `delete_record` |

`tools/list` returns only the tools the token can call. The Camila user's own
permissions still apply underneath: a scope never grants more than the user has.

### 8.4 Protocol updates needed regardless of OAuth

**Done on 2026-12-07** in this installation, on the legacy `?mcp=1` endpoint
(see [../design.md](../design.md) §Protocol and §Security); `/mcp` will reuse
the same handler.

- Negotiate `protocolVersion`: answer with the client's version if it is one of
  `2025-03-26`, `2025-06-18`, `2025-11-25` (and later ones once supported),
  otherwise the latest supported.
- `GET`/`DELETE` on `/mcp` → 405.
- Validate `Origin` when present (spec requirement against DNS rebinding):
  reject browser origins other than the app's own.
- Tool results are limited by Claude to ~150,000 characters: `list_records`
  should cap `size` (e.g. 200) and say so in the tool description.

---

## 9. Implementation notes

### Why opaque tokens and an in-house AS

- Authorization server and resource server are the **same PHP app with the same
  database**: a DB lookup per request is trivial, and revocation is immediate.
  JWTs would add signing-key generation, storage and rotation on every
  installation, and still need a DB check to support revocation.
- The protocol surface Claude needs is small (code + PKCE, refresh rotation,
  CIMD/DCR, two metadata documents). `league/oauth2-server` covers code and
  refresh but **not** CIMD or DCR, and imposes JWT access tokens with RSA keys
  plus a `defuse` encryption key; the integration cost is higher than the code
  it saves.
- No custom cryptography: `random_bytes`, `hash('sha256')`, `hash_equals`,
  `password_hash`. PKCE S256 is one line.

### Where the code goes

| File | Role |
|---|---|
| `camila/api/cf_oauth.inc.php` (new) | `CamilaOAuth`: configuration, routing of `/mcp` and `/oauth/*`, protected-resource and AS metadata, jwks, discovery document, 401/403 challenge, token validation, table creation; `CamilaMcpPrincipal` |
| `camila/api/cf_oauth_server.inc.php` (new) | `CamilaOAuthServer`: authorize (GET/POST), token, register, revoke, client resolution (CIMD fetch, DCR), redirect policy, rate limit, purge. Loaded only for those four paths |
| `camila/api/cf_oauth_consent.inc.php` (new) | consent / error page HTML (Bulma, Italian labels) |
| `camila/views/cf_login.inc.php` | `camila_next=oauth`: back to the pending authorization after login (§5.2 step 5) |
| `camila/api/cf_mcp_handler.inc.php` | bearer check, scopes, principal, protocol updates (§8) |
| `camila/api/cf_api_controller.inc.php` | intercepts `cf_api.php/mcp` and `cf_api.php/oauth/*` before the CRUD router, like `?mcp=1` (**done**) |
| `camila/api.include.php` | `ApiKeyDbAuthMiddleware`: principal check (§8.2) (**done**) |
| `camila/tables/camila_oauth_*.xml` (new) | schema |
| `camila/cli/CLI.php` (new command `mcp-oauth`) | `enable` / `disable` / `status` / `revoke <username>`: writes or removes `app/<app>/.well-known/openid-configuration` (and the Apache `.htaccess` beside it) from the same builder that serves `R/oauth/metadata` (§4.1) |
| `app/<app>/.well-known/` (generated) | discovery file; per-app switch; never edited by hand, not in version control |
| `camila/header.php` | `camila_redirect` limited to relative in-app paths |

**Routing: intercept, not public handlers (changed in phase 2).** The first plan
was to register `/mcp` and `/oauth/*` as public handlers in `Api`, extended to
return a full PSR-7 response, because plugin wrappers can only return JSON. The
implementation intercepts them in `cf_api_controller.inc.php` instead, right
after `new Api($config)` and before the legacy `?mcp=1` check: the path is
`REQUEST_URI` minus `SCRIPT_NAME` (the same base path the router strips), and
`CamilaOAuth::dispatch()` writes status, headers and body itself, then `exit`.
Reasons: the handlers need `WWW-Authenticate`, `Location`, `Cache-Control` and
HTML bodies; the legacy MCP handler already works this way; and `Api` stays
untouched. `$api` is still created first, because MCP tools run through it.

---

## 10. Security checklist

Prerequisites — **before** enabling on any server:

- [ ] HTTPS on 443 with a valid certificate; HTTP → HTTPS redirect.
- [x] `camila_redirect` open redirect fixed (used by §5.2 step 5):
      `camila_safe_redirect_url()` in `camila.php` accepts only same-site paths;
      used by `header.php` and `views/cf_redirect.inc.php`.
- [x] Framework tables through the API: **not a hole**, contrary to the first
      audit. The CRUD API only reflects tables starting with `CAMILA_TABLE_WORKP`
      (`GenericReflection::getTables`), so `camila_pages`, `camila_plugins`,
      `camila_worktables*` are never reachable, for admins either.
- [x] `?_sys` / `?_replica` limited to admins (they let any user forge audit
      fields and record ids): see `specs/api/records/design.md`.
- [x] `cli.php` blocked, login SQL injection fixed, session hardening.

All of the above were done in this installation on 2026-12-07, **not yet in the
framework repository** nor on the remote servers.

Built into the design:

- [x] PKCE S256 only; `plain` refused.
- [x] Exact redirect URI match against the §6.3 allowlist; errors before
      validation never redirect.
- [x] Consent page shows the redirect host and the Camila user; CSRF token;
      `X-Frame-Options: DENY` / `frame-ancestors 'none'` (no clickjacking).
- [x] Audience check on every MCP request; tokens refused by the REST API.
- [x] Refresh rotation with replay detection → revoke grant.
- [x] Code reuse → revoke grant.
- [x] CIMD fetch: https, no redirects, public IP pinned, size and time limits.
- [x] Rate limits on `/oauth/token`, `/oauth/revoke` (shared bucket) and
      `/oauth/register`: 30 requests a minute per client IP, counted in a file
      per bucket and IP hash under `CAMILA_TMP_DIR` (`flock`). Behind a reverse
      proxy all clients share the proxy's address, hence one budget.
- [x] Tokens and codes stored hashed; never in logs or URLs (except the code in
      the redirect, as the protocol requires).
- [x] `Cache-Control: no-store` on token responses (and every OAuth response).
- [x] Grants are revoked when the user is deleted or leaves the allowed groups
      (checked at code exchange, at refresh and at each MCP call).

---

## 11. Open decisions

| # | Question | Proposal |
|---|---|---|
| 1 | Which groups may authorize Claude? | `admin` only at first (`CAMILA_MCP_OAUTH_GROUPS`) |
| 2 | Is DCR needed, or is CIMD enough? | Keep DCR on: it is Claude's fallback and possibly what Claude Code uses |
| 3 | Where do users see and revoke their grants? | For now `mcp-oauth revoke <username>` (CLI) and the client's own revocation. A section in the admin users page listing grants with **Revoca** stays for phase 4 |
| 4 | Table creation on existing installations | **Decided, implemented:** created on first use without drop (§7.1). `mcp-oauth enable` (§4.1) may call the same `ensureTables()` |
| 5 | Web server on the remote hosts | Unknown: no rewrites are needed any more, but check nginx vs Apache for the content type of the discovery file and for a dotfile deny that would block `/app/<app>/.well-known/` (§4.1) |
| 8 | Does Claude accept the discovery file served as `application/octet-stream` / `text/plain`? | Expected yes (body parsed as JSON); verify in phase 5 before adding the content-type configuration of §4.1 |
| 6 | Token lifetimes | 1 h access, 30 d sliding refresh |
| 7 | Read-only by default? | Consent page pre-selects only `mcp:read`; `mcp:write` is an explicit checkbox |

---

## 12. Phases

1. **Prerequisites** (§10 first block) and protocol updates (§8.4). Done
   2026-12-07 in this installation, except HTTPS, which is per server.
2. **Resource server**: `/mcp` route, 401 challenge, protected-resource
   metadata, principal mechanism, scopes. Testable with a token inserted by hand.
   Done 2026-12-07 in this installation, tested with php-cgi and tokens
   inserted by hand: feature switch (constant + file), 401 / `invalid_token` /
   403 `insufficient_scope`, every rejection of §5.5 (expired, revoked token,
   revoked grant, other resource, refresh used as access, user gone, group not
   allowed), scope filtering of `tools/list`, full CRUD as the token's user,
   `Origin` refusal, bearer refused by the REST API, legacy `?mcp=1` unchanged.
   Not tested with a real Claude client: tokens can only be issued in phase 3.
3. **Authorization server**: metadata, `mcp-oauth` CLI command and discovery
   file, authorize + consent, token (code + refresh), CIMD, DCR, revoke.
   Done 2026-12-08 in this installation, tested with php-cgi end to end:
   `mcp-oauth enable` / `status` / `disable` / `revoke`; DCR (public and
   `client_secret_basic`, foreign redirect refused); authorize without session →
   login → resume → consent; HTML in the client name escaped; user outside the
   allowed groups refused; wrong CSRF and replayed consent refused; **Nega** →
   `access_denied`; missing PKCE, other `resource`, unknown scope → error
   redirect; unknown client and foreign redirect → error page; loopback redirect
   with another port accepted; wrong verifier refused; code → tokens → MCP
   calls; no checkbox → read-only tools and 403 on a write; code reuse, refresh
   replay and concurrent-use paths revoke the grant; scope widening on refresh
   refused; rotation kills the old access token; revoke of an access token
   (refresh still works), of a refresh token (grant gone), with a foreign
   `client_id` (ignored), of garbage (200); client secret missing, wrong, or
   sent with the wrong method → 401; CIMD URLs on `127.0.0.1`, `localhost` or
   port 8443 refused. Not tested: a real CIMD fetch, rate limiting, purge.
4. **Management**: grant list and revocation; purge of expired rows.
5. **End-to-end test** with a real Claude custom connector on a remote HTTPS
   server; with Claude Code against the same server.

### Test plan (per phase)

- No token / bad token / expired token / revoked grant → 401 with the right header.
- Token for another resource → 401 `invalid_token`.
- `mcp:read` token calling `create_record` → 403 `insufficient_scope`.
- PKCE: wrong verifier → `invalid_grant`; `plain` method → refused at authorize.
- Code used twice → second fails, grant revoked.
- Refresh replay → `invalid_grant`, grant revoked, access token dead.
- Redirect URI not in allowlist (authorize, CIMD, DCR) → refused, no redirect.
- CIMD with mismatching `client_id`, redirect to a private IP, oversize body → refused.
- User removed from allowed group → next MCP call 401, next refresh `invalid_grant`.
- Feature not configured → all new URLs 404; `?mcp=1` + `X-API-Key` unchanged.
- Constant defined, discovery file absent → `/mcp` and `/oauth/*` 404; a token
  issued before the file was removed → 404, and works again once `enable` runs.
- `mcp-oauth enable` → file content equals `R/oauth/metadata` byte for byte;
  `issuer` equals the URL prefix of the file; `status` flags a file left stale
  by a change of `CAMILA_MCP_OAUTH_RESOURCE`; `enable` without the constant or
  with an `http://` resource → refused, no file written.
- Discovery through the three URLs of §4.1: first two 404, third 200 with the
  document; record the `Content-Type` actually served on each target server.
- Two apps on the same host, only one enabled → the other answers 404 on its
  discovery URL and on `/mcp`.
