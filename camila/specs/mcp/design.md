# MCP Server

Exposes the Camila data API to Claude Code via the Model Context Protocol (Streamable HTTP transport).

## Architecture

The MCP handler is an intercept inside `cf_api_controller.inc.php`. When `?mcp=1` is present on the request URL, `CamilaMcpHandler` is loaded and handles the JSON-RPC 2.0 conversation. Normal API traffic is unaffected.

```
Claude Code
    │  POST /app/<appdir>/cf_api.php?mcp=1
    │  X-API-Key: <token>
    │  Content-Type: application/json
    │  Body: {"jsonrpc":"2.0","id":1,"method":"tools/call","params":{...}}
    ▼
cf_api_controller.inc.php
    → new Api($config)          ← plugins, auth, column mapping all baked in
    → isset($_GET['mcp'])       ← intercept here
    → CamilaMcpHandler->handle()
        → JSON-RPC dispatch
        → apiCall() builds synthetic request via RequestFactory::fromString()
        → $api->handle($syntheticRequest)  ← same $api, real auth pipeline
        → return JSON-RPC response
```

**Key property:** synthetic requests carry the `X-API-Key` header from the original request. `apiKeyDbAuth` authenticates the user → audit fields (`created_by`, `last_upd_by`) and authorization rules work exactly as in normal web requests.

## Setup (once per app)

1. Pick a user that MCP should run as (typically an admin account).
2. Set their `token` column to a random UUID:
   ```sql
   UPDATE <app>_camila_users SET token = '<uuid>' WHERE username = 'admin';
   ```
   With `CAMILA_AUTH_TOKEN_HASHING` on, the table keeps only the SHA-256 of the token: a value written by hand in clear still works and is replaced by its hash the first time it is used, and the `.mcp.json` entry keeps the clear value ([../auth/token-hashing.md](../auth/token-hashing.md)).
3. Add an MCP server entry to `.mcp.json` in the Claude Code project root:
   ```json
   {
     "mcpServers": {
       "camila": {
         "type": "http",
         "url": "http://localhost/app/<appdir>/cf_api.php?mcp=1",
         "headers": { "X-API-Key": "<uuid>" }
       }
     }
   }
   ```

## Setup with OAuth (Claude custom connector)

1. On a server reachable over HTTPS on port 443, define in the app config
   `CAMILA_MCP_OAUTH_RESOURCE` = `https://<host>/app/<appdir>/cf_api.php/mcp`
   (optional: `CAMILA_MCP_OAUTH_GROUPS`, default the admin group).
2. `php cli.php mcp-oauth enable` in the app folder (tables + discovery file);
   `php cli.php mcp-oauth status` to check.
3. In Claude, add a custom connector with that URL. The browser opens the Camila
   login, then a consent page (**Consenti** / **Nega**; writing needs its own
   checkbox). Tools then run as that Camila user.
4. `php cli.php mcp-oauth revoke <username>` ends a user's access; `disable`
   turns the whole feature off for the app.

Details: [oauth/design.md](oauth/design.md).

## Exposed tools

| Tool | Method + path | Description |
|---|---|---|
| `app_status` | `GET /status/app` | App name + server timestamp |
| `list_tables` | `GET /tables` | All non-internal table names |
| `describe_table` | `GET /columns/{table}` | Column schema for a table |
| `list_records` | `GET /records/{table}` | List with filters, sort, pagination |
| `get_record` | `GET /records/{table}/{id}` | Single record by ID |
| `create_record` | `POST /records/{table}` | Create new record |
| `update_record` | `PATCH /records/{table}/{id}` | Partial update |
| `delete_record` | `DELETE /records/{table}/{id}` | Delete record |

All tools use the same column-name mapping as the REST API (Camila names → kebab-case). Excluded internal columns (`created`, `last_upd`, `grp`, etc.) are never visible. See [records design](../api/records/design.md) for filter operators and column mapping details.

## Files

| File | Role |
|---|---|
| `camila/api/cf_mcp_handler.inc.php` | MCP handler class (both modes: `X-API-Key`, and OAuth with a validated token) |
| `camila/api/cf_oauth.inc.php` | OAuth for `cf_api.php/mcp`: routing, metadata, token validation, challenge, principal |
| `camila/api/cf_oauth_server.inc.php` | OAuth authorization server: authorize, token, register, revoke, CIMD |
| `camila/api/cf_oauth_consent.inc.php` | consent and error pages |
| `camila/cli/CLI.php` | `mcp-oauth enable / disable / status / revoke <username>` |
| `camila/tables/camila_oauth_*.xml` | OAuth tables (clients, grants, tokens) |
| `camila/api/cf_api_controller.inc.php` | Intercept (`isset($_GET['mcp'])`) |

## Protocol

- Transport: Streamable HTTP (JSON-RPC 2.0 over POST). `GET` and `DELETE` return
  `405` with `Allow: POST`: there is no server-initiated stream and no session.
- Protocol version: `initialize` answers with the client's `protocolVersion` when
  it is one of `2025-11-25`, `2025-06-18`, `2025-03-26`, `2024-11-05`, otherwise
  with the newest (`CamilaMcpHandler::PROTOCOL_VERSIONS`).
- Notifications (no `id`): server returns HTTP 202, no body
- Errors: tool results set `isError: true` and include the API error payload as text
- `list_records` always paginates: `size` defaults to 100 and is capped at 200,
  `page` defaults to 1, and the answer carries `results` (total count). Claude
  truncates tool results at about 150,000 characters, and without a limit the
  API would return the whole table. The handler sends `page=N,S` to the API:
  `page` and `size` as two parameters would page by the API default of 20.

## Security

- Protocol methods (`initialize`, `ping`, `tools/list`) do not require authentication — they return metadata only.
- All data tool calls (`list_tables`, `list_records`, `create_record`, etc.) go through the full Camila auth pipeline. Without a valid `X-API-Key` token the API returns 401, surfaced as `isError: true` in the tool result.
- `Origin` check against DNS rebinding: a request carrying an `Origin` header is
  refused with `403` unless its host is a loopback name (`localhost`,
  `127.0.0.1`, `::1`), the host of `CAMILA_MCP_OAUTH_RESOURCE`, or one listed in
  the optional `CAMILA_MCP_ALLOWED_ORIGINS` (comma separated hosts). The
  request's own `Host` is not trusted, because under DNS rebinding it is the
  attacker's name too. Clients that are not browsers (Claude Code, Claude's
  connectors) send no `Origin` and are not affected.
- The handler does not add extra IP restrictions; deploy behind a firewall or bind nginx to localhost if the endpoint should not be publicly reachable.
- OAuth 2.1 for Claude custom connectors, with Camila as its own authorization server, on a new `cf_api.php/mcp` endpoint: see [oauth/design.md](oauth/design.md). Implemented: resource server (bearer check, 401 challenge, scopes, running tools as the token's user) and authorization server (login + consent, PKCE, refresh rotation, DCR, CIMD, revocation). Enabled per app with `php cli.php mcp-oauth enable`; not yet tried with a real Claude connector. On `/mcp` every method, `initialize` and `tools/list` included, requires a token. `?mcp=1` with `X-API-Key` is unchanged.
- One API call per MCP request: the CRUD router authenticates only the first request of an `Api` instance (it consumes its middlewares), so `apiCall()` refuses a second one. See oauth/design.md §8.2.
