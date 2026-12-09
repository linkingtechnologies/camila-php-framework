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
 * OAuth 2.1 authorization server for the MCP endpoint (phase 3):
 * cf_api.php/oauth/authorize, /token, /register, /revoke.
 * Spec: camila/specs/mcp/oauth/design.md §5.2-§5.4, §6, §7, §10.
 *
 * Loaded by CamilaOAuth::dispatch() only, after the feature switch passed.
 */

require_once(__DIR__ . '/cf_oauth_consent.inc.php');

class CamilaOAuthServer
{
    // The only hosted redirect URI accepted (§6.3).
    const CLAUDE_REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    const CODE_TTL    = 60;   // authorization code, seconds
    const PENDING_TTL = 600;  // authorize request waiting for login/consent

    // CIMD documents are cached for max-age clamped to this range (§6.1).
    const CIMD_MIN_TTL  = 3600;
    const CIMD_MAX_TTL  = 86400;
    const CIMD_MAX_SIZE = 65536;

    // Requests per minute and per IP on /token and /register (§10).
    const RATE_LIMIT = 30;

    // DCR clients unused for this long are purged (§6.2).
    const DCR_IDLE_TTL = 30 * 86400;

    const SESSION_KEY = 'camila_oauth_pending';

    public static function dispatch(string $path, string $method): void
    {
        switch ($path) {
            case '/oauth/authorize':
                if ($method === 'GET') {
                    self::authorizeGet();
                } elseif ($method === 'POST') {
                    self::authorizePost();
                } else {
                    self::methodNotAllowed('GET, POST');
                }
                return;
            case '/oauth/token':
                $method === 'POST' ? self::token() : self::methodNotAllowed('POST');
                return;
            case '/oauth/register':
                if (!CamilaOAuth::dcrEnabled()) {
                    CamilaOAuth::sendJson(404, ['error' => 'not_found']);
                    return;
                }
                $method === 'POST' ? self::register() : self::methodNotAllowed('POST');
                return;
            case '/oauth/revoke':
                $method === 'POST' ? self::revoke() : self::methodNotAllowed('POST');
                return;
        }
        CamilaOAuth::sendJson(404, ['error' => 'not_found']);
    }

    // =========================================================================
    // Authorize (§5.2, §5.3)
    // =========================================================================

    private static function authorizeGet(): void
    {
        if (!CamilaOAuth::ensureTables()) {
            camila_oauth_error_page(500, 'Errore interno', 'Impossibile preparare le tabelle OAuth.');
            return;
        }

        // Back from the Camila login page: continue the stored request.
        if (isset($_GET['resume'])) {
            $pending = self::pending();
            if ($pending === null) {
                camila_oauth_error_page(400, 'Richiesta scaduta',
                    'La richiesta di autorizzazione è scaduta o non è più valida. Ripeti la connessione dal client.');
                return;
            }
            self::consentOrLogin($pending);
            return;
        }

        $q = $_GET;

        // 1. Client and redirect URI first: until both are validated, every
        //    error is shown here and never redirected (§5.2 step 2).
        $clientId = is_string($q['client_id'] ?? null) ? $q['client_id'] : '';
        $client = $clientId !== '' ? self::resolveClient($clientId) : null;
        if ($client === null) {
            camila_oauth_error_page(400, 'Client non riconosciuto',
                'Il client che chiede l\'accesso non è registrato o il suo documento non è valido.');
            return;
        }
        $redirect = is_string($q['redirect_uri'] ?? null) ? $q['redirect_uri'] : '';
        if ($redirect === '' && count($client['redirect_uris']) === 1) {
            $redirect = (string) $client['redirect_uris'][0];
        }
        if (!self::redirectAllowedByPolicy($redirect) || !self::redirectMatches($redirect, $client['redirect_uris'])) {
            camila_oauth_error_page(400, 'Indirizzo di ritorno non consentito',
                'L\'indirizzo a cui il client chiede di tornare non è tra quelli ammessi.');
            return;
        }
        $state = is_string($q['state'] ?? null) ? $q['state'] : null;

        // 2. From here on, protocol errors go back to the client (§5.2 step 3).
        if (($q['response_type'] ?? '') !== 'code') {
            self::redirectError($redirect, 'unsupported_response_type', $state);
            return;
        }
        $challenge = is_string($q['code_challenge'] ?? null) ? $q['code_challenge'] : '';
        if (($q['code_challenge_method'] ?? '') !== 'S256' || !preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $challenge)) {
            self::redirectError($redirect, 'invalid_request', $state, 'PKCE with S256 is required');
            return;
        }
        if (isset($q['resource']) && $q['resource'] !== CamilaOAuth::resource()) {
            self::redirectError($redirect, 'invalid_target', $state);
            return;
        }
        $scopes = self::requestedScopes($q['scope'] ?? '');
        if ($scopes === null) {
            self::redirectError($redirect, 'invalid_scope', $state);
            return;
        }

        $pending = [
            'client_id'      => $client['client_id'],
            'client_name'    => $client['client_name'],
            'redirect_uri'   => $redirect,
            'state'          => $state,
            'code_challenge' => $challenge,
            'scopes'         => $scopes,
            'created'        => time(),
            'csrf'           => self::randomToken(),
            'user_id'        => null,
        ];
        self::storePending($pending);
        self::consentOrLogin($pending);
    }

    /** Logged in and allowed → consent page; otherwise login or error (§5.2 steps 5-7). */
    private static function consentOrLogin(array $pending): void
    {
        $user = self::currentUser();
        if ($user === null) {
            // The login page sends the browser back here (cf_login.inc.php,
            // camila_next=oauth). Fixed target, nothing taken from the request.
            self::redirect(self::appPath() . '/cf_login.php?camila_next=oauth');
            return;
        }
        if (!CamilaOAuth::userAllowed($user)) {
            camila_oauth_error_page(403, 'Utente non abilitato',
                'L\'utente ' . $user['username'] . ' non può autorizzare client MCP. Chiedi a un amministratore.');
            return;
        }

        // The consent is bound to this user: the POST must come from the same one.
        $pending['user_id'] = (int) $user['id'];
        self::storePending($pending);

        camila_oauth_consent_page([
            'action'       => self::scriptName() . '/oauth/authorize',
            'csrf'         => $pending['csrf'],
            'client_name'  => $pending['client_name'],
            'redirect_host'=> (string) parse_url($pending['redirect_uri'], PHP_URL_HOST),
            'username'     => $user['username'],
            'app_name'     => defined('CAMILA_APPLICATION_NAME') ? (string) CAMILA_APPLICATION_NAME : '',
            'wants_write'  => in_array(CamilaOAuth::SCOPE_WRITE, $pending['scopes'], true),
            'css'          => self::rootPath() . '/lib/bulma/css/bulma.min.css',
        ]);
    }

    private static function authorizePost(): void
    {
        $pending = self::pending();
        if ($pending === null) {
            camila_oauth_error_page(400, 'Richiesta scaduta',
                'La richiesta di autorizzazione è scaduta o non è più valida. Ripeti la connessione dal client.');
            return;
        }
        $csrf = is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '';
        $user = self::currentUser();
        if ($csrf === '' || !hash_equals((string) $pending['csrf'], $csrf)
            || $user === null || (int) $user['id'] !== (int) $pending['user_id']
            || !CamilaOAuth::userAllowed($user)) {
            camila_oauth_error_page(400, 'Richiesta non valida',
                'La conferma non corrisponde alla richiesta in corso. Ripeti la connessione dal client.');
            return;
        }

        // One decision per request: a reload cannot replay it.
        self::clearPending();

        if (($_POST['decision'] ?? '') !== 'allow') {
            CamilaLoginAudit::record(CamilaLoginAudit::OAUTH_DENY, 'oauth', (string) $user['username'], (int) $user['id']);
            self::redirectError($pending['redirect_uri'], 'access_denied', $pending['state']);
            return;
        }

        // mcp:write only if the client asked for it and the user ticked it
        // (§11 decision 7: read-only unless explicitly allowed).
        $scopes = [CamilaOAuth::SCOPE_READ];
        if (in_array(CamilaOAuth::SCOPE_WRITE, $pending['scopes'], true) && ($_POST['write'] ?? '') === '1') {
            $scopes[] = CamilaOAuth::SCOPE_WRITE;
        }
        $scope = implode(' ', $scopes);

        global $_CAMILA;
        $db = $_CAMILA['db'];
        $grantId = self::uuid();
        $now = CamilaOAuth::now();
        $db->Execute('INSERT INTO ' . CamilaOAuth::table('camila_oauth_grants')
            . ' (id, user_id, client_id, scope, resource, created) VALUES (?, ?, ?, ?, ?, ?)',
            [$grantId, (int) $user['id'], $pending['client_id'], $scope, CamilaOAuth::resource(), $now]);

        $code = self::randomToken();
        $db->Execute('INSERT INTO ' . CamilaOAuth::table('camila_oauth_tokens')
            . ' (token_hash, kind, grant_id, client_id, redirect_uri, code_challenge, scope, resource, created, expires_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [hash('sha256', $code), 'code', $grantId, $pending['client_id'], $pending['redirect_uri'],
             $pending['code_challenge'], $scope, CamilaOAuth::resource(), $now, CamilaOAuth::now(self::CODE_TTL)]);

        CamilaLoginAudit::record(CamilaLoginAudit::OAUTH_ALLOW, 'oauth', (string) $user['username'], (int) $user['id'], $scope);

        $params = ['code' => $code];
        if ($pending['state'] !== null) {
            $params['state'] = $pending['state'];
        }
        $params['iss'] = CamilaOAuth::issuer();
        self::redirect(self::appendQuery($pending['redirect_uri'], $params));
    }

    /**
     * The Camila user logged in with this browser session, or null. Stricter
     * than the web pages: like the API, the session must be the one bound to
     * the user at login (users.session_id) and not past users.session_end.
     */
    private static function currentUser(): ?array
    {
        $key = CAMILA_APPLICATION_NAME . '_logged_user';
        $username = isset($_SESSION[$key]) ? (string) $_SESSION[$key] : '';
        if ($username === '' || session_id() === '') {
            return null;
        }
        $u = CamilaOAuth::fetchRow('SELECT id, username, grp, session_id, session_end FROM ' . CAMILA_TABLE_USERS
            . ' WHERE lower(username) = ?', [strtolower($username)]);
        if ($u === null || (string) $u['session_id'] !== session_id()) {
            return null;
        }
        $end = CamilaOAuth::isEmpty($u['session_end']) ? false : strtotime((string) $u['session_end']);
        if ($end === false || $end <= time()) {
            return null;
        }
        return $u;
    }

    /** Validated scopes, or null if any is unknown. Empty → mcp:read. */
    private static function requestedScopes($scope): ?array
    {
        $scope = is_string($scope) ? trim($scope) : '';
        if ($scope === '') {
            return [CamilaOAuth::SCOPE_READ];
        }
        $out = [];
        foreach (preg_split('/\s+/', $scope) as $s) {
            if ($s !== CamilaOAuth::SCOPE_READ && $s !== CamilaOAuth::SCOPE_WRITE) {
                return null;
            }
            if (!in_array($s, $out, true)) {
                $out[] = $s;
            }
        }
        return $out;
    }

    // --- pending request, kept in the PHP session (§5.2 step 4) -------------

    private static function pending(): ?array
    {
        $p = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($p) || (int) ($p['created'] ?? 0) <= time() - self::PENDING_TTL) {
            return null;
        }
        return $p;
    }

    private static function storePending(array $pending): void
    {
        self::withSession(function () use ($pending) {
            $_SESSION[self::SESSION_KEY] = $pending;
        });
    }

    private static function clearPending(): void
    {
        self::withSession(function () {
            unset($_SESSION[self::SESSION_KEY]);
        });
    }

    /** The API controller closes the session early; reopen it to write. */
    private static function withSession(callable $fn): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
        $fn();
        session_write_close();
    }

    // =========================================================================
    // Token endpoint (§5.4)
    // =========================================================================

    private static function token(): void
    {
        if (self::rateLimited('token')) {
            self::tokenError(429, 'slow_down', 'Too many requests');
            return;
        }
        if (!CamilaOAuth::ensureTables()) {
            self::tokenError(500, 'server_error');
            return;
        }
        if (mt_rand(1, 100) === 1) {
            self::purge();
        }

        $p = $_POST;
        [$clientId, $secret, $method] = self::clientCredentials($p);
        $client = $clientId !== '' ? self::resolveClient($clientId) : null;
        if ($client === null || !self::authenticateClient($client, $secret, $method)) {
            self::tokenError(401, 'invalid_client', null, ['WWW-Authenticate: Basic realm="oauth"']);
            return;
        }

        $grantType = is_string($p['grant_type'] ?? null) ? $p['grant_type'] : '';
        if ($grantType === 'authorization_code') {
            self::codeGrant($p, $client);
        } elseif ($grantType === 'refresh_token') {
            self::refreshGrant($p, $client);
        } else {
            self::tokenError(400, 'unsupported_grant_type');
        }
    }

    private static function codeGrant(array $p, array $client): void
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $T = CamilaOAuth::table('camila_oauth_tokens');

        $code = is_string($p['code'] ?? null) ? $p['code'] : '';
        if (!preg_match('/^[A-Za-z0-9_\-]{43}$/', $code)) {
            self::tokenError(400, 'invalid_grant');
            return;
        }
        $hash = hash('sha256', $code);
        $t = CamilaOAuth::fetchRow('SELECT * FROM ' . $T . ' WHERE token_hash = ?', [$hash]);
        if ($t === null || $t['kind'] !== 'code' || $t['client_id'] !== $client['client_id']) {
            self::tokenError(400, 'invalid_grant');
            return;
        }
        // A code used twice: someone else may hold it. Revoke everything the
        // first use produced (RFC 6749 §4.1.2).
        if (!CamilaOAuth::isEmpty($t['used_at'])) {
            self::revokeGrant((string) $t['grant_id']);
            self::tokenError(400, 'invalid_grant');
            return;
        }
        if (!CamilaOAuth::isEmpty($t['revoked_at']) || CamilaOAuth::isPast($t['expires_at'])) {
            self::tokenError(400, 'invalid_grant');
            return;
        }
        if (!is_string($p['redirect_uri'] ?? null) || $p['redirect_uri'] !== $t['redirect_uri']) {
            self::tokenError(400, 'invalid_grant', 'redirect_uri mismatch');
            return;
        }
        if (isset($p['resource']) && $p['resource'] !== CamilaOAuth::resource()) {
            self::tokenError(400, 'invalid_target');
            return;
        }
        $verifier = is_string($p['code_verifier'] ?? null) ? $p['code_verifier'] : '';
        if (!preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier)
            || !hash_equals((string) $t['code_challenge'], self::b64url(hash('sha256', $verifier, true)))) {
            self::tokenError(400, 'invalid_grant', 'PKCE verification failed');
            return;
        }

        // Mark used before issuing anything; a concurrent second use loses here.
        $db->Execute('UPDATE ' . $T . ' SET used_at = ? WHERE token_hash = ? AND used_at IS NULL',
            [CamilaOAuth::now(), $hash]);
        if ((int) $db->Affected_Rows() !== 1) {
            self::revokeGrant((string) $t['grant_id']);
            self::tokenError(400, 'invalid_grant');
            return;
        }

        $grant = self::liveGrant((string) $t['grant_id']);
        if ($grant === null) {
            self::tokenError(400, 'invalid_grant');
            return;
        }
        self::touchClient($client);
        self::sendTokens($grant, $client['client_id'], (string) $t['scope']);
    }

    private static function refreshGrant(array $p, array $client): void
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $T = CamilaOAuth::table('camila_oauth_tokens');

        $rt = is_string($p['refresh_token'] ?? null) ? $p['refresh_token'] : '';
        if (!preg_match('/^cmrt_[A-Za-z0-9_\-]{43}$/', $rt)) {
            self::tokenError(400, 'invalid_grant');
            return;
        }
        $hash = hash('sha256', $rt);
        $t = CamilaOAuth::fetchRow('SELECT * FROM ' . $T . ' WHERE token_hash = ?', [$hash]);
        if ($t === null || $t['kind'] !== 'refresh' || $t['client_id'] !== $client['client_id']) {
            self::tokenError(400, 'invalid_grant');
            return;
        }
        // Rotation: a refresh token already exchanged is a replay. Whoever
        // presents it, the grant is no longer trustworthy (§5.4).
        if (!CamilaOAuth::isEmpty($t['replaced_by'])) {
            self::revokeGrant((string) $t['grant_id']);
            self::tokenError(400, 'invalid_grant');
            return;
        }
        if (!CamilaOAuth::isEmpty($t['revoked_at']) || CamilaOAuth::isPast($t['expires_at'])) {
            self::tokenError(400, 'invalid_grant');
            return;
        }
        if (isset($p['resource']) && $p['resource'] !== CamilaOAuth::resource()) {
            self::tokenError(400, 'invalid_target');
            return;
        }
        $scope = (string) $t['scope'];
        if (isset($p['scope']) && is_string($p['scope']) && trim($p['scope']) !== '') {
            $requested = preg_split('/\s+/', trim($p['scope']));
            $held = preg_split('/\s+/', $scope);
            if (array_diff($requested, $held)) {
                self::tokenError(400, 'invalid_scope');
                return;
            }
            $scope = implode(' ', array_values(array_unique($requested)));
        }

        $grant = self::liveGrant((string) $t['grant_id']);
        if ($grant === null) {
            self::tokenError(400, 'invalid_grant');
            return;
        }

        // Generate the new pair first, so the old token can point at its
        // successor; the conditional update makes a concurrent replay lose.
        [$access, $refresh] = [self::newToken('cmat_'), self::newToken('cmrt_')];
        $db->Execute('UPDATE ' . $T . ' SET replaced_by = ?, used_at = ? WHERE token_hash = ? AND replaced_by IS NULL',
            [hash('sha256', $refresh), CamilaOAuth::now(), $hash]);
        if ((int) $db->Affected_Rows() !== 1) {
            self::revokeGrant((string) $t['grant_id']);
            self::tokenError(400, 'invalid_grant');
            return;
        }
        // The previous access tokens of this grant end with the rotation.
        $db->Execute('UPDATE ' . $T . " SET revoked_at = ? WHERE grant_id = ? AND kind = 'access' AND revoked_at IS NULL",
            [CamilaOAuth::now(), (string) $grant['id']]);

        self::touchClient($client);
        self::sendTokens($grant, $client['client_id'], $scope, $access, $refresh);
    }

    /**
     * The grant if it is not revoked and its user still exists and may use
     * MCP; otherwise the grant is revoked and null returned (§5.4 step 4).
     */
    private static function liveGrant(string $grantId): ?array
    {
        $g = CamilaOAuth::fetchRow('SELECT * FROM ' . CamilaOAuth::table('camila_oauth_grants') . ' WHERE id = ?', [$grantId]);
        if ($g === null || !CamilaOAuth::isEmpty($g['revoked_at'])) {
            return null;
        }
        $u = CamilaOAuth::fetchRow('SELECT id, username, grp FROM ' . CAMILA_TABLE_USERS . ' WHERE id = ?', [(int) $g['user_id']]);
        if ($u === null || !CamilaOAuth::userAllowed($u)) {
            self::revokeGrant($grantId);
            return null;
        }
        return $g;
    }

    private static function sendTokens(array $grant, string $clientId, string $scope, ?string $access = null, ?string $refresh = null): void
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $access = $access ?? self::newToken('cmat_');
        $refresh = $refresh ?? self::newToken('cmrt_');
        $now = CamilaOAuth::now();
        $sql = 'INSERT INTO ' . CamilaOAuth::table('camila_oauth_tokens')
            . ' (token_hash, kind, grant_id, client_id, scope, resource, created, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
        $db->Execute($sql, [hash('sha256', $access), 'access', $grant['id'], $clientId, $scope,
            CamilaOAuth::resource(), $now, CamilaOAuth::now(CamilaOAuth::accessTtl())]);
        $db->Execute($sql, [hash('sha256', $refresh), 'refresh', $grant['id'], $clientId, $scope,
            CamilaOAuth::resource(), $now, CamilaOAuth::now(CamilaOAuth::refreshTtl())]);

        CamilaOAuth::sendJson(200, [
            'access_token'  => $access,
            'token_type'    => 'Bearer',
            'expires_in'    => CamilaOAuth::accessTtl(),
            'refresh_token' => $refresh,
            'scope'         => $scope,
        ], ['Pragma: no-cache']);
    }

    private static function revokeGrant(string $grantId): void
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $now = CamilaOAuth::now();
        $db->Execute('UPDATE ' . CamilaOAuth::table('camila_oauth_grants') . ' SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL',
            [$now, $grantId]);
        $db->Execute('UPDATE ' . CamilaOAuth::table('camila_oauth_tokens') . ' SET revoked_at = ? WHERE grant_id = ? AND revoked_at IS NULL',
            [$now, $grantId]);
    }

    /** RFC 6749 §5.2 error. */
    private static function tokenError(int $status, string $error, ?string $description = null, array $headers = []): void
    {
        $body = ['error' => $error];
        if ($description !== null) {
            $body['error_description'] = $description;
        }
        CamilaOAuth::sendJson($status, $body, array_merge(['Pragma: no-cache'], $headers));
    }

    /**
     * [client_id, secret or null, 'basic'|'post'|'none'] from the Basic header
     * or the form (RFC 6749 §2.3.1). Basic credentials are form-urlencoded.
     */
    private static function clientCredentials(array $p): array
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (preg_match('/^Basic +([A-Za-z0-9+\/=]+) *$/i', (string) $h, $m)) {
            $dec = base64_decode($m[1], true);
            if ($dec !== false && strpos($dec, ':') !== false) {
                [$id, $secret] = explode(':', $dec, 2);
                return [urldecode($id), urldecode($secret), 'basic'];
            }
        }
        $id = is_string($p['client_id'] ?? null) ? $p['client_id'] : '';
        if (is_string($p['client_secret'] ?? null) && $p['client_secret'] !== '') {
            return [$id, $p['client_secret'], 'post'];
        }
        return [$id, null, 'none'];
    }

    private static function authenticateClient(array $client, ?string $secret, string $method): bool
    {
        if ($client['auth_method'] === 'none') {
            return $method === 'none';
        }
        $expected = $client['auth_method'] === 'client_secret_basic' ? 'basic' : 'post';
        return $method === $expected && $secret !== null
            && !CamilaOAuth::isEmpty($client['secret_hash']) && password_verify($secret, (string) $client['secret_hash']);
    }

    // =========================================================================
    // Revocation (RFC 7009)
    // =========================================================================

    private static function revoke(): void
    {
        if (self::rateLimited('token')) {
            self::tokenError(429, 'slow_down');
            return;
        }
        if (!CamilaOAuth::ensureTables()) {
            self::tokenError(500, 'server_error');
            return;
        }
        $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
        [$clientId, ,] = self::clientCredentials($_POST);
        if ($token !== '') {
            $t = CamilaOAuth::fetchRow('SELECT * FROM ' . CamilaOAuth::table('camila_oauth_tokens') . ' WHERE token_hash = ?',
                [hash('sha256', $token)]);
            // The token proves itself; a client_id, if given, must match.
            if ($t !== null && ($clientId === '' || $clientId === $t['client_id'])) {
                if ($t['kind'] === 'access') {
                    global $_CAMILA;
                    $_CAMILA['db']->Execute('UPDATE ' . CamilaOAuth::table('camila_oauth_tokens')
                        . ' SET revoked_at = ? WHERE token_hash = ? AND revoked_at IS NULL', [CamilaOAuth::now(), $t['token_hash']]);
                } else {
                    // A refresh token (or code) stands for the whole grant.
                    self::revokeGrant((string) $t['grant_id']);
                }
            }
        }
        // Always 200, whether or not the token existed (RFC 7009 §2.2).
        CamilaOAuth::sendJson(200, []);
    }

    // =========================================================================
    // Clients (§6)
    // =========================================================================

    /**
     * ['client_id', 'type', 'client_name', 'redirect_uris' => string[],
     *  'auth_method', 'secret_hash'] or null. An https client_id is a CIMD
     * document URL (fetched and cached); anything else a DCR registration.
     */
    public static function resolveClient(string $clientId): ?array
    {
        if (strlen($clientId) > 500) {
            return null;
        }
        $row = CamilaOAuth::fetchRow('SELECT * FROM ' . CamilaOAuth::table('camila_oauth_clients') . ' WHERE id = ?',
            [hash('sha256', $clientId)]);

        if (strpos($clientId, 'https://') === 0) {
            if ($row === null || $row['type'] !== 'cimd' || CamilaOAuth::isPast($row['expires_at'])) {
                $row = self::fetchCimd($clientId);
                if ($row === null) {
                    return null;
                }
            }
        } elseif ($row === null || $row['type'] !== 'dcr') {
            return null;
        }
        if ($row['client_id'] !== $clientId) {
            return null;
        }
        $uris = json_decode((string) $row['redirect_uris'], true);
        $row['redirect_uris'] = is_array($uris) ? array_values(array_filter($uris, 'is_string')) : [];
        return $row;
    }

    /**
     * Fetches and caches a Client ID Metadata Document (§6.1), with the SSRF
     * guards of §10: https on 443 only, no redirects, 5 s, 64 KB, every
     * resolved address public, connection pinned to the checked address.
     */
    private static function fetchCimd(string $url): ?array
    {
        $p = parse_url($url);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])
            || isset($p['user']) || isset($p['pass']) || isset($p['fragment'])
            || (isset($p['port']) && (int) $p['port'] !== 443)
            || empty($p['path']) || $p['path'] === '/') {
            return null;
        }
        $host = strtolower($p['host']);
        $ips = self::publicAddresses($host);
        if (!$ips || !function_exists('curl_init')) {
            return null;
        }
        $pin = strpos($ips[0], ':') !== false ? '[' . $ips[0] . ']' : $ips[0];

        $body = '';
        $tooBig = false;
        $maxAge = null;
        $ch = curl_init($url);
        $opts = [
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_RESOLVE        => [$host . ':443:' . $pin],
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_USERAGENT      => 'Camila-OAuth/1.0',
            CURLOPT_HEADERFUNCTION => function ($ch, $h) use (&$maxAge) {
                if (preg_match('/^cache-control:.*max-age=(\d+)/i', $h, $m)) {
                    $maxAge = (int) $m[1];
                }
                return strlen($h);
            },
            CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body, &$tooBig) {
                if (strlen($body) + strlen($chunk) > self::CIMD_MAX_SIZE) {
                    $tooBig = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ];
        // Windows PHP builds ship no CA bundle: use the system store there,
        // unless one is configured.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && !ini_get('curl.cainfo')) {
            $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        curl_setopt_array($ch, $opts);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($ok === false || $tooBig || $status !== 200) {
            return null;
        }

        $doc = json_decode($body, true);
        if (!is_array($doc) || ($doc['client_id'] ?? null) !== $url
            || !is_array($doc['redirect_uris'] ?? null) || !$doc['redirect_uris']) {
            return null;
        }
        // A metadata document cannot carry a secret: public clients only.
        $auth = $doc['token_endpoint_auth_method'] ?? 'none';
        if ($auth !== 'none') {
            return null;
        }
        $uris = array_values(array_filter($doc['redirect_uris'], fn($u) => is_string($u) && self::redirectAllowedByPolicy($u)));
        if (!$uris) {
            return null;
        }
        $name = is_string($doc['client_name'] ?? null) && $doc['client_name'] !== '' ? $doc['client_name'] : $host;

        $ttl = min(self::CIMD_MAX_TTL, max(self::CIMD_MIN_TTL, (int) ($maxAge ?? self::CIMD_MIN_TTL)));
        $row = [
            'id'            => hash('sha256', $url),
            'client_id'     => $url,
            'type'          => 'cimd',
            'client_name'   => mb_substr($name, 0, 200),
            'redirect_uris' => json_encode($uris, JSON_UNESCAPED_SLASHES),
            'auth_method'   => 'none',
            'secret_hash'   => null,
            'fetched_at'    => CamilaOAuth::now(),
            'expires_at'    => CamilaOAuth::now($ttl),
        ];
        self::saveClient($row);
        return $row;
    }

    /** Every address of $host, only if all of them are public; else []. */
    private static function publicAddresses(string $host): array
    {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, $flags) ? [$host] : [];
        }
        $ips = gethostbynamel($host) ?: [];
        $aaaa = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($aaaa as $r) {
            if (!empty($r['ipv6'])) {
                $ips[] = $r['ipv6'];
            }
        }
        if (!$ips) {
            return [];
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, $flags)) {
                return [];
            }
        }
        return array_values(array_unique($ips));
    }

    /** Dynamic Client Registration, RFC 7591 (§6.2). */
    private static function register(): void
    {
        if (self::rateLimited('register')) {
            CamilaOAuth::sendJson(429, ['error' => 'slow_down']);
            return;
        }
        if (!CamilaOAuth::ensureTables()) {
            CamilaOAuth::sendJson(500, ['error' => 'server_error']);
            return;
        }
        $req = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($req)) {
            self::registerError('invalid_client_metadata', 'JSON body required');
            return;
        }

        $uris = $req['redirect_uris'] ?? null;
        if (!is_array($uris) || !$uris || count($uris) > 10) {
            self::registerError('invalid_redirect_uri', 'redirect_uris required');
            return;
        }
        foreach ($uris as $u) {
            if (!is_string($u) || !self::redirectAllowedByPolicy($u)) {
                self::registerError('invalid_redirect_uri', 'redirect URI not allowed');
                return;
            }
        }
        $grantTypes = $req['grant_types'] ?? ['authorization_code'];
        if (!is_array($grantTypes) || array_diff($grantTypes, ['authorization_code', 'refresh_token'])) {
            self::registerError('invalid_client_metadata', 'unsupported grant_types');
            return;
        }
        $responseTypes = $req['response_types'] ?? ['code'];
        if (!is_array($responseTypes) || array_values(array_unique($responseTypes)) !== ['code']) {
            self::registerError('invalid_client_metadata', 'unsupported response_types');
            return;
        }
        $auth = $req['token_endpoint_auth_method'] ?? 'none';
        if (!in_array($auth, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
            self::registerError('invalid_client_metadata', 'unsupported token_endpoint_auth_method');
            return;
        }
        $name = is_string($req['client_name'] ?? null) && $req['client_name'] !== '' ? $req['client_name'] : 'Client MCP';

        $clientId = self::randomToken();
        $secret = $auth === 'none' ? null : self::randomToken();
        self::saveClient([
            'id'            => hash('sha256', $clientId),
            'client_id'     => $clientId,
            'type'          => 'dcr',
            'client_name'   => mb_substr($name, 0, 200),
            'redirect_uris' => json_encode(array_values($uris), JSON_UNESCAPED_SLASHES),
            'auth_method'   => $auth,
            'secret_hash'   => $secret === null ? null : password_hash($secret, PASSWORD_DEFAULT),
            'created'       => CamilaOAuth::now(),
        ]);

        $out = [
            'client_id'                  => $clientId,
            'client_id_issued_at'        => time(),
            'client_name'                => $name,
            'redirect_uris'              => array_values($uris),
            'grant_types'                => array_values($grantTypes),
            'response_types'             => ['code'],
            'token_endpoint_auth_method' => $auth,
        ];
        if ($secret !== null) {
            $out['client_secret'] = $secret;
            $out['client_secret_expires_at'] = 0;
        }
        CamilaOAuth::sendJson(201, $out);
    }

    private static function registerError(string $error, string $description): void
    {
        CamilaOAuth::sendJson(400, ['error' => $error, 'error_description' => $description]);
    }

    /** Insert or replace a client row (keyed by sha256 of client_id). */
    private static function saveClient(array $row): void
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $C = CamilaOAuth::table('camila_oauth_clients');
        $db->Execute('DELETE FROM ' . $C . ' WHERE id = ?', [$row['id']]);
        $cols = array_keys($row);
        $db->Execute('INSERT INTO ' . $C . ' (' . implode(', ', $cols) . ') VALUES ('
            . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($row));
    }

    private static function touchClient(array $client): void
    {
        global $_CAMILA;
        $_CAMILA['db']->Execute('UPDATE ' . CamilaOAuth::table('camila_oauth_clients') . ' SET last_used = ? WHERE id = ?',
            [CamilaOAuth::now(), hash('sha256', $client['client_id'])]);
    }

    // --- redirect URI policy (§6.3) ----------------------------------------

    /** Claude's callback, a loopback http URI, or an extra exact URI from config. */
    public static function redirectAllowedByPolicy(string $uri): bool
    {
        if ($uri === self::CLAUDE_REDIRECT || self::isLoopbackRedirect($uri)) {
            return true;
        }
        if (defined('CAMILA_MCP_OAUTH_EXTRA_REDIRECTS')) {
            foreach (explode(',', (string) CAMILA_MCP_OAUTH_EXTRA_REDIRECTS) as $x) {
                if (trim($x) !== '' && $uri === trim($x)) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function isLoopbackRedirect(string $uri): bool
    {
        $p = parse_url($uri);
        return is_array($p) && ($p['scheme'] ?? '') === 'http'
            && in_array(strtolower($p['host'] ?? ''), ['localhost', '127.0.0.1'], true)
            && !isset($p['user']) && !isset($p['pass']) && !isset($p['fragment']);
    }

    /** Exact match, or for loopback URIs a match ignoring the port (RFC 8252 §7.3). */
    private static function redirectMatches(string $requested, array $registered): bool
    {
        foreach ($registered as $r) {
            if ($requested === $r) {
                return true;
            }
            if (self::isLoopbackRedirect($requested) && self::isLoopbackRedirect($r)
                && self::withoutPort($requested) === self::withoutPort($r)) {
                return true;
            }
        }
        return false;
    }

    private static function withoutPort(string $uri): string
    {
        $p = parse_url($uri);
        return strtolower($p['scheme']) . '://' . strtolower($p['host']) . ($p['path'] ?? '')
            . (isset($p['query']) ? '?' . $p['query'] : '');
    }

    // =========================================================================
    // Housekeeping and helpers
    // =========================================================================

    /** Removes expired tokens and idle DCR clients (1 token request in 100). */
    private static function purge(): void
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $db->Execute('DELETE FROM ' . CamilaOAuth::table('camila_oauth_tokens') . ' WHERE expires_at < ?', [CamilaOAuth::now()]);
        $cutoff = CamilaOAuth::now(-self::DCR_IDLE_TTL);
        $db->Execute('DELETE FROM ' . CamilaOAuth::table('camila_oauth_clients')
            . " WHERE type = 'dcr' AND ((last_used IS NULL AND created < ?) OR last_used < ?)", [$cutoff, $cutoff]);
    }

    /**
     * At most RATE_LIMIT requests a minute per client IP and bucket, counted
     * in a small file under CAMILA_TMP_DIR. Behind a reverse proxy every
     * client shares the proxy's address, hence one shared budget.
     */
    private static function rateLimited(string $bucket): bool
    {
        $dir = defined('CAMILA_TMP_DIR') ? (string) CAMILA_TMP_DIR : sys_get_temp_dir();
        $file = rtrim($dir, '/\\') . '/oauth-rl-' . $bucket . '-' . substr(hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 16);
        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            return false;
        }
        flock($fh, LOCK_EX);
        $d = json_decode((string) stream_get_contents($fh), true);
        $now = time();
        if (!is_array($d) || (int) ($d['t'] ?? 0) <= $now - 60) {
            $d = ['t' => $now, 'n' => 0];
        }
        $d['n']++;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($d));
        flock($fh, LOCK_UN);
        fclose($fh);
        return $d['n'] > self::RATE_LIMIT;
    }

    private static function redirectError(string $redirect, string $error, ?string $state, ?string $description = null): void
    {
        $params = ['error' => $error];
        if ($description !== null) {
            $params['error_description'] = $description;
        }
        if ($state !== null) {
            $params['state'] = $state;
        }
        $params['iss'] = CamilaOAuth::issuer();
        self::redirect(self::appendQuery($redirect, $params));
    }

    private static function redirect(string $url): void
    {
        header('Location: ' . $url);
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        http_response_code(302);
    }

    private static function appendQuery(string $url, array $params): string
    {
        return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private static function methodNotAllowed(string $allow): void
    {
        CamilaOAuth::sendJson(405, ['error' => 'method_not_allowed'], ['Allow: ' . $allow]);
    }

    /** cf_api.php's own path, prefix and all (e.g. /app/segreteriacampo/cf_api.php). */
    private static function scriptName(): string
    {
        return (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    }

    /** The app folder's path: /app/<app>. */
    private static function appPath(): string
    {
        return rtrim(str_replace('\\', '/', dirname(self::scriptName())), '/');
    }

    /** The web root above app/<app> (where lib/ lives). */
    private static function rootPath(): string
    {
        return rtrim(str_replace('\\', '/', dirname(dirname(self::appPath()))), '/');
    }

    private static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /** 32 random bytes, base64url: 43 characters. */
    private static function randomToken(): string
    {
        return self::b64url(random_bytes(32));
    }

    private static function newToken(string $prefix): string
    {
        return $prefix . self::randomToken();
    }

    private static function uuid(): string
    {
        return function_exists('camila_generate_uuid') ? camila_generate_uuid() : bin2hex(random_bytes(16));
    }
}
