<?php
/*  This File is part of Camila PHP Framework
    Copyright (C) 2006-2026 Umberto Bresciani

    Camila PHP Framework is free software: you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    (at your option) any later version.

    Camila PHP Framework is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with Camila PHP Framework. If not, see <http://www.gnu.org/licenses/>. */

/**
 * OAuth 2.1 for the MCP endpoint, with Camila as its own authorization server.
 * Spec: camila/specs/mcp/oauth/design.md.
 *
 * This file holds the resource server side (phase 2): the cf_api.php/mcp
 * endpoint protected by bearer tokens, the 401 challenge and the protected
 * resource metadata. Token issuance (authorize, token, register, revoke) is
 * phase 3.
 *
 * Loaded by cf_api_controller.inc.php only for cf_api.php/mcp and
 * cf_api.php/oauth/*.
 */

/**
 * The Camila user an MCP tool call runs as, once its bearer token has been
 * validated. Process-local: nothing in the HTTP request can set it.
 * ApiKeyDbAuthMiddleware reads it before looking at any header (§8.2).
 */
final class CamilaMcpPrincipal
{
    private static $userId = null;

    public static function set(int $userId): void
    {
        self::$userId = $userId;
    }

    public static function get(): ?int
    {
        return self::$userId;
    }

    public static function clear(): void
    {
        self::$userId = null;
    }
}

class CamilaOAuth
{
    const SCOPE_READ  = 'mcp:read';
    const SCOPE_WRITE = 'mcp:write';

    const RESOURCE_SUFFIX = '/cf_api.php/mcp';

    const TABLES = ['camila_oauth_clients', 'camila_oauth_grants', 'camila_oauth_tokens'];

    // Last-used timestamps are written at most this often (seconds).
    const TOUCH_INTERVAL = 60;

    private static $tablesChecked = false;

    // -------------------------------------------------------------------------
    // Configuration
    // -------------------------------------------------------------------------

    /** CAMILA_MCP_OAUTH_RESOURCE, or '' when not defined. */
    public static function resource(): string
    {
        return defined('CAMILA_MCP_OAUTH_RESOURCE') ? (string) CAMILA_MCP_OAUTH_RESOURCE : '';
    }

    /**
     * The resource URL is usable: https (http only for a loopback host, for
     * local tests with Claude Code), lowercase scheme and host, no query or
     * fragment, ending in /cf_api.php/mcp.
     */
    public static function isConfigured(): bool
    {
        $r = self::resource();
        if (!preg_match('#^(https|http)://([a-z0-9.\-]+|\[::1\])(:[0-9]+)?(/[^?\#\s]*)$#', $r, $m)) {
            return false;
        }
        if ($m[1] === 'http' && !in_array($m[2], ['localhost', '127.0.0.1', '[::1]'], true)) {
            return false;
        }
        return substr($r, -strlen(self::RESOURCE_SUFFIX)) === self::RESOURCE_SUFFIX;
    }

    /** The app's base URL: https://host/app/<app> (§3). */
    public static function issuer(): string
    {
        return substr(self::resource(), 0, -strlen(self::RESOURCE_SUFFIX));
    }

    /** R = https://host/app/<app>/cf_api.php (§4). */
    public static function apiUrl(): string
    {
        return substr(self::resource(), 0, -strlen('/mcp'));
    }

    public static function protectedResourceUrl(): string
    {
        return self::apiUrl() . '/oauth/protected-resource';
    }

    /** The discovery file whose presence switches the feature on (§4.1). */
    public static function discoveryFile(): string
    {
        return rtrim(CAMILA_APP_PATH, '/\\') . '/.well-known/openid-configuration';
    }

    /** On only with the constant set and valid and the discovery file present (§3). */
    public static function isEnabled(): bool
    {
        return self::isConfigured() && is_file(self::discoveryFile());
    }

    public static function accessTtl(): int
    {
        return defined('CAMILA_MCP_OAUTH_ACCESS_TTL') ? max(60, (int) CAMILA_MCP_OAUTH_ACCESS_TTL) : 3600;
    }

    public static function refreshTtl(): int
    {
        return defined('CAMILA_MCP_OAUTH_REFRESH_TTL') ? max(3600, (int) CAMILA_MCP_OAUTH_REFRESH_TTL) : 30 * 24 * 3600;
    }

    /** Dynamic Client Registration: on unless CAMILA_MCP_OAUTH_DCR is false. */
    public static function dcrEnabled(): bool
    {
        return !defined('CAMILA_MCP_OAUTH_DCR') || (bool) CAMILA_MCP_OAUTH_DCR;
    }

    /**
     * Authorization server metadata (§4.1): RFC 8414 plus the fields OpenID
     * Connect Discovery requires, because the document is served at
     * .well-known/openid-configuration. No ID token is ever issued.
     */
    public static function authorizationServerMetadata(): array
    {
        $r = self::apiUrl();
        $authMethods = self::dcrEnabled() ? ['none', 'client_secret_post', 'client_secret_basic'] : ['none'];
        $m = [
            'issuer'                 => self::issuer(),
            'authorization_endpoint' => $r . '/oauth/authorize',
            'token_endpoint'         => $r . '/oauth/token',
        ];
        if (self::dcrEnabled()) {
            $m['registration_endpoint'] = $r . '/oauth/register';
        }
        return $m + [
            'revocation_endpoint'                            => $r . '/oauth/revoke',
            'jwks_uri'                                       => $r . '/oauth/jwks',
            'scopes_supported'                               => [self::SCOPE_READ, self::SCOPE_WRITE],
            'response_types_supported'                       => ['code'],
            'grant_types_supported'                          => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported'               => ['S256'],
            'token_endpoint_auth_methods_supported'          => $authMethods,
            'revocation_endpoint_auth_methods_supported'     => $authMethods,
            'client_id_metadata_document_supported'          => true,
            'authorization_response_iss_parameter_supported' => true,
            'subject_types_supported'                        => ['public'],
            'id_token_signing_alg_values_supported'          => ['RS256'],
        ];
    }

    /** The exact bytes of the discovery file (written by `cli.php mcp-oauth enable`). */
    public static function discoveryDocument(): string
    {
        return json_encode(self::authorizationServerMetadata(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }

    // -------------------------------------------------------------------------
    // Routing
    // -------------------------------------------------------------------------

    /**
     * Serves cf_api.php/mcp and cf_api.php/oauth/*. Writes the response itself
     * (status, headers, body), like the legacy ?mcp=1 handler.
     */
    public static function dispatch(string $path, $api, string $basePath): void
    {
        if (!self::isEnabled()) {
            self::sendJson(404, ['error' => 'not_found']);
            return;
        }

        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        if ($path === '/mcp') {
            self::serveMcp($method, $api, $basePath);
            return;
        }

        $getDocs = [
            '/oauth/protected-resource' => fn() => self::protectedResourceMetadata(),
            '/oauth/metadata'           => fn() => self::authorizationServerMetadata(),
            // OIDC requires jwks_uri; nothing is signed, so the set is empty.
            '/oauth/jwks'               => fn() => ['keys' => []],
        ];
        if (isset($getDocs[$path])) {
            if ($method !== 'GET') {
                self::sendJson(405, ['error' => 'method_not_allowed'], ['Allow: GET']);
                return;
            }
            self::sendJson(200, $getDocs[$path]());
            return;
        }

        // Authorization server endpoints (phase 3).
        if (in_array($path, ['/oauth/authorize', '/oauth/token', '/oauth/register', '/oauth/revoke'], true)) {
            require_once(__DIR__ . '/cf_oauth_server.inc.php');
            CamilaOAuthServer::dispatch($path, $method);
            return;
        }

        self::sendJson(404, ['error' => 'not_found']);
    }

    /** RFC 9728 document; `resource` must equal the MCP URL exactly. */
    public static function protectedResourceMetadata(): array
    {
        return [
            'resource'                 => self::resource(),
            'authorization_servers'    => [self::issuer()],
            'scopes_supported'         => [self::SCOPE_READ, self::SCOPE_WRITE],
            'bearer_methods_supported' => ['header'],
            'resource_name'            => defined('CAMILA_APPLICATION_NAME') ? (string) CAMILA_APPLICATION_NAME : 'Camila',
        ];
    }

    // -------------------------------------------------------------------------
    // MCP endpoint (§5.5)
    // -------------------------------------------------------------------------

    private static function serveMcp(string $method, $api, string $basePath): void
    {
        // No server-initiated stream (GET) and no sessions (DELETE).
        if ($method !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            return;
        }

        // Every method needs a token, initialize and tools/list included:
        // Claude starts OAuth only when it gets a 401.
        $token = self::bearerToken();
        if ($token === null) {
            self::challenge(401);
            return;
        }

        $ctx = self::validateAccessToken($token);
        if ($ctx === null) {
            self::challenge(401, 'invalid_token');
            return;
        }

        require_once(__DIR__ . '/cf_mcp_handler.inc.php');
        (new CamilaMcpHandler($api, '', $basePath, $ctx))->handle();
    }

    /** The token from `Authorization: Bearer`, or null. Never from the query string. */
    public static function bearerToken(): ?string
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($h === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strcasecmp($k, 'Authorization') === 0) {
                    $h = (string) $v;
                    break;
                }
            }
        }
        if (!preg_match('/^Bearer +([A-Za-z0-9\-._~+\/]+=*) *$/i', (string) $h, $m)) {
            return null;
        }
        return $m[1];
    }

    /**
     * 401 / 403 with the WWW-Authenticate header Claude reads (§8.1).
     * $error: null (no token), 'invalid_token' or 'insufficient_scope'.
     */
    public static function challenge(int $status, ?string $error = null, $rpcId = null): void
    {
        $parts = [];
        if ($error !== null) {
            $parts[] = 'error="' . $error . '"';
        }
        if ($error === null || $error === 'insufficient_scope') {
            $parts[] = 'scope="' . self::SCOPE_READ . ' ' . self::SCOPE_WRITE . '"';
        }
        $parts[] = 'resource_metadata="' . self::protectedResourceUrl() . '"';

        $message = $error === 'insufficient_scope' ? 'Insufficient scope'
            : ($error === 'invalid_token' ? 'Invalid or expired token' : 'Authentication required');

        self::sendJson($status,
            ['jsonrpc' => '2.0', 'id' => $rpcId, 'error' => ['code' => -32001, 'message' => $message]],
            ['WWW-Authenticate: Bearer ' . implode(', ', $parts)]);
    }

    // -------------------------------------------------------------------------
    // Tokens
    // -------------------------------------------------------------------------

    public static function table(string $name): string
    {
        return CAMILA_APPLICATION_PREFIX . $name;
    }

    /**
     * Validates an access token for this resource and returns
     * ['user_id' => int, 'username' => string, 'scopes' => string[], 'grant_id' => string],
     * or null on any failure (the caller answers 401 invalid_token).
     */
    public static function validateAccessToken(string $token): ?array
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];

        if (!preg_match('/^cmat_[A-Za-z0-9_\-]{43}$/', $token)) {
            return null;
        }
        if (!self::ensureTables()) {
            return null;
        }

        $hash = hash('sha256', $token);
        $t = self::fetchRow('SELECT * FROM ' . self::table('camila_oauth_tokens') . ' WHERE token_hash = ?', [$hash]);
        if ($t === null || !hash_equals((string) $t['token_hash'], $hash)) {
            return null;
        }
        if ($t['kind'] !== 'access' || !self::isEmpty($t['revoked_at']) || self::isPast($t['expires_at'])) {
            return null;
        }
        // Audience check: a token issued for another resource is refused.
        if ((string) $t['resource'] !== self::resource()) {
            return null;
        }

        $g = self::fetchRow('SELECT * FROM ' . self::table('camila_oauth_grants') . ' WHERE id = ?', [(string) $t['grant_id']]);
        if ($g === null || !self::isEmpty($g['revoked_at']) || (string) $g['resource'] !== self::resource()) {
            return null;
        }

        $u = self::fetchRow('SELECT id, username, grp FROM ' . CAMILA_TABLE_USERS . ' WHERE id = ?', [(int) $g['user_id']]);
        if ($u === null || !self::userAllowed($u)) {
            return null;
        }

        $lastUsed = self::parseTime($g['last_used']);
        if ($lastUsed === false || $lastUsed <= time() - self::TOUCH_INTERVAL) {
            $db->Execute('UPDATE ' . self::table('camila_oauth_grants') . ' SET last_used = ? WHERE id = ?',
                [self::now(), (string) $g['id']]);
        }

        return [
            'user_id'  => (int) $u['id'],
            'username' => (string) $u['username'],
            'scopes'   => self::parseScopes((string) $t['scope']),
            'grant_id' => (string) $g['id'],
        ];
    }

    /** Known scopes only; mcp:write implies mcp:read (§8.3). */
    public static function parseScopes(string $scope): array
    {
        $out = [];
        foreach (preg_split('/\s+/', trim($scope)) as $s) {
            if (($s === self::SCOPE_READ || $s === self::SCOPE_WRITE) && !in_array($s, $out, true)) {
                $out[] = $s;
            }
        }
        if (in_array(self::SCOPE_WRITE, $out, true) && !in_array(self::SCOPE_READ, $out, true)) {
            $out[] = self::SCOPE_READ;
        }
        return $out;
    }

    /**
     * The user's group is one of CAMILA_MCP_OAUTH_GROUPS (default: the admin
     * group). Checked on every call, so a user moved out of the allowed groups
     * loses access without revoking anything.
     */
    public static function userAllowed(array $user): bool
    {
        $group = ((string) ($user['grp'] ?? '')) === '' ? CAMILA_ADM_USER_GROUP : (string) $user['grp'];
        $allowed = defined('CAMILA_MCP_OAUTH_GROUPS')
            ? array_filter(array_map('trim', explode(',', (string) CAMILA_MCP_OAUTH_GROUPS)), 'strlen')
            : [CAMILA_ADM_USER_GROUP];
        return in_array($group, $allowed, true);
    }

    /**
     * Creates the OAuth tables if missing, without dropping anything (§7.1).
     * Once per request. New installations get them from camila/tables/ at reset.
     */
    public static function ensureTables(): bool
    {
        global $_CAMILA;
        if (self::$tablesChecked) {
            return true;
        }
        $db = $_CAMILA['db'];
        $existing = array_map('strtolower', (array) $db->MetaTables('TABLES'));
        foreach (self::TABLES as $name) {
            if (in_array(strtolower(self::table($name)), $existing, true)) {
                continue;
            }
            require_once(dirname(__DIR__) . '/db/schema.inc.php');
            create_table(rtrim(CAMILA_TABLES_DIR, '/\\') . '/' . $name . '.xml', CAMILA_APPLICATION_PREFIX, $db, false);
        }
        $existing = array_map('strtolower', (array) $db->MetaTables('TABLES'));
        foreach (self::TABLES as $name) {
            if (!in_array(strtolower(self::table($name)), $existing, true)) {
                return false;
            }
        }
        self::$tablesChecked = true;
        return true;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * One row as an associative array, or null. Releases the statement before
     * returning: the ADOdb sqlite3 driver neither finalizes the result on
     * Close() nor drops the connection's reference to it, so the SQLite read
     * lock would last until the next query, and the CRUD API's own connection
     * would then fail to write with "database is locked".
     */
    public static function fetchRow(string $sql, array $params): ?array
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $rs = $db->Execute($sql, $params);
        $row = ($rs && !$rs->EOF) ? $rs->fields : null;
        if ($rs) {
            if ($rs->_queryID instanceof \SQLite3Result) {
                $rs->_queryID->finalize();
            }
            $rs->Close();
            $db->_queryID = false;
        }
        return (is_array($row) && !empty($row)) ? $row : null;
    }

    // OAuth timestamps are stored in UTC, so a change of the app's timezone
    // (or a server in another one) cannot shift expiry times.
    public static function now(int $offset = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $offset);
    }

    /** Unix time of a stored UTC timestamp, or false. */
    public static function parseTime($v)
    {
        return self::isEmpty($v) ? false : strtotime((string) $v . ' UTC');
    }

    public static function isEmpty($v): bool
    {
        return $v === null || $v === '';
    }

    /** True when $v is missing, unparsable or not in the future. */
    public static function isPast($v): bool
    {
        $ts = self::parseTime($v);
        return $ts === false || $ts <= time();
    }

    public static function sendJson(int $status, array $data, array $headers = []): void
    {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        foreach ($headers as $h) {
            header($h);
        }
        // After the headers: PHP turns any response with WWW-Authenticate into
        // a 401, which would hide the 403 of insufficient_scope.
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
