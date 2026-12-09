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
 * Login audit: one row per authentication event, successful or not.
 * Specification: specs/auth/login-audit.md.
 *
 * Off by default (CAMILA_LOGIN_AUDIT). The table lives in the application
 * database, next to the users' sessions and the MFA state, whatever
 * CAMILA_AUTH_DSN says.
 *
 * Never stores a password or a token. Recording must never get in the way of
 * a login: every failure here is swallowed.
 */
class CamilaLoginAudit
{
    const TABLE = 'camila_login_audit';

    // Events
    const LOGIN_OK       = 'login_ok';        // session created (camila_login_complete)
    const LOGIN_FAIL     = 'login_fail';      // web / OpenID login refused
    const MFA_REQUIRED   = 'mfa_required';    // password right, second factor asked
    const MFA_FAIL       = 'mfa_fail';        // wrong code
    const MFA_LOCKED     = 'mfa_locked';      // code refused: the user is locked
    const API_LOGIN_OK   = 'api_login_ok';    // POST cf_api.php/login
    const API_LOGIN_FAIL = 'api_login_fail';
    const APIKEY_FAIL    = 'apikey_fail';     // X-API-Key not matching any user
    const OAUTH_ALLOW    = 'oauth_allow';     // MCP connector authorized
    const OAUTH_DENY     = 'oauth_deny';
    const LOGOUT         = 'logout';

    const EVENTS = [
        self::LOGIN_OK, self::LOGIN_FAIL, self::MFA_REQUIRED, self::MFA_FAIL, self::MFA_LOCKED,
        self::API_LOGIN_OK, self::API_LOGIN_FAIL, self::APIKEY_FAIL,
        self::OAUTH_ALLOW, self::OAUTH_DENY, self::LOGOUT,
    ];

    // Events an anonymous caller can produce without limit: at most one row per
    // event and address in this many seconds, so they cannot fill the table.
    const THROTTLED = [self::APIKEY_FAIL];
    const THROTTLE_SECS = 60;

    const DEFAULT_DAYS = 365;
    const PURGE_ONE_IN = 200;   // a purge runs on about 1 write in this many

    private static $tableChecked = false;

    public static function isEnabled(): bool
    {
        return defined('CAMILA_LOGIN_AUDIT') && (bool) CAMILA_LOGIN_AUDIT;
    }

    public static function retentionDays(): int
    {
        $d = defined('CAMILA_LOGIN_AUDIT_DAYS') ? (int) CAMILA_LOGIN_AUDIT_DAYS : self::DEFAULT_DAYS;
        return $d > 0 ? $d : self::DEFAULT_DAYS;
    }

    public static function table(): string
    {
        return CAMILA_APPLICATION_PREFIX . self::TABLE;
    }

    /** True when the table exists (without creating it). */
    public static function tableExists(): bool
    {
        global $_CAMILA;
        $db = $_CAMILA['db'] ?? null;
        return $db && in_array(strtolower(self::table()), array_map('strtolower', (array) $db->MetaTables('TABLES')), true);
    }

    /** Creates the table on first use (never drops). */
    public static function ensureTable(): bool
    {
        global $_CAMILA;
        if (self::$tableChecked) {
            return true;
        }
        $db = $_CAMILA['db'] ?? null;
        if (!$db) {
            return false;
        }
        $has = fn() => in_array(strtolower(self::table()), array_map('strtolower', (array) $db->MetaTables('TABLES')), true);
        if (!$has()) {
            require_once(__DIR__ . '/db/schema.inc.php');
            create_table(rtrim(CAMILA_TABLES_DIR, '/\\') . '/' . self::TABLE . '.xml', CAMILA_APPLICATION_PREFIX, $db, false);
            if (!$has()) {
                return false;
            }
        }
        self::$tableChecked = true;
        return true;
    }

    /**
     * Records an event. $username is what was typed or matched, cut to 64
     * characters: it can be a password typed in the wrong field, so it is
     * only ever shown to administrators and kept short.
     */
    public static function record(string $event, string $channel, string $username = '', ?int $userId = null, string $reason = ''): void
    {
        if (!self::isEnabled()) {
            return;
        }
        try {
            global $_CAMILA;
            $db = $_CAMILA['db'] ?? null;
            if (!$db || !self::ensureTable()) {
                return;
            }
            $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
            $now = gmdate('Y-m-d H:i:s');

            if (in_array($event, self::THROTTLED, true)) {
                $rs = $db->Execute(
                    'SELECT COUNT(*) AS c FROM ' . self::table() . ' WHERE event = ? AND ip = ? AND ts > ?',
                    [$event, $ip, gmdate('Y-m-d H:i:s', time() - self::THROTTLE_SECS)]
                );
                if ($rs && !$rs->EOF && (int) array_values($rs->fields)[0] > 0) {
                    return;
                }
            }

            $db->Execute(
                'INSERT INTO ' . self::table() . ' (ts, event, channel, username, user_id, ip, user_agent, reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $now, $event, substr($channel, 0, 12),
                    self::cut($username, 64), $userId,
                    $ip, self::cut((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 200), substr($reason, 0, 48),
                ]
            );

            if (random_int(1, self::PURGE_ONE_IN) === 1) {
                self::purge(self::retentionDays());
            }
        } catch (\Throwable $e) {
            // Never break a login because of the log.
        }
    }

    private static function cut(string $s, int $max): string
    {
        // Control characters out (a log line must stay one line), then multibyte-safe cut.
        $s = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $s) ?? '';
        return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
    }

    /** Deletes the rows older than $days. Returns how many, or null on error. */
    public static function purge(int $days): ?int
    {
        global $_CAMILA;
        $db = $_CAMILA['db'] ?? null;
        if (!$db || $days < 1 || !self::ensureTable()) {
            return null;
        }
        $cut = gmdate('Y-m-d H:i:s', time() - $days * 86400);
        $n = self::count('ts < ?', [$cut]);
        if ($db->Execute('DELETE FROM ' . self::table() . ' WHERE ts < ?', [$cut]) === false) {
            return null;
        }
        return $n;
    }

    public static function count(string $where = '', array $params = []): int
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $rs = $db->Execute('SELECT COUNT(*) AS c FROM ' . self::table() . ($where !== '' ? ' WHERE ' . $where : ''), $params);
        return ($rs && !$rs->EOF) ? (int) array_values($rs->fields)[0] : 0;
    }

    /**
     * The rows for the administrator's page, newest first.
     * $f: username (contains), event, result ('ok'|'fail'), from, to (UTC
     * 'Y-m-d' or 'Y-m-d H:i:s'), ip (exact). Returns [records, results].
     */
    public static function search(array $f, int $page = 1, int $size = 50): array
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        if (!self::ensureTable()) {
            return ['records' => [], 'results' => 0];
        }
        $where = [];
        $p = [];
        if (($f['username'] ?? '') !== '') {
            $where[] = 'UPPER(username) LIKE UPPER(?)';
            $p[] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $f['username']) . '%';
        }
        if (in_array($f['event'] ?? '', self::EVENTS, true)) {
            $where[] = 'event = ?';
            $p[] = $f['event'];
        }
        $okEvents = [self::LOGIN_OK, self::API_LOGIN_OK, self::OAUTH_ALLOW];
        $failEvents = [self::LOGIN_FAIL, self::MFA_FAIL, self::MFA_LOCKED, self::API_LOGIN_FAIL, self::APIKEY_FAIL, self::OAUTH_DENY];
        if (($f['result'] ?? '') === 'ok') {
            $where[] = 'event IN (' . implode(',', array_fill(0, count($okEvents), '?')) . ')';
            $p = array_merge($p, $okEvents);
        } elseif (($f['result'] ?? '') === 'fail') {
            $where[] = 'event IN (' . implode(',', array_fill(0, count($failEvents), '?')) . ')';
            $p = array_merge($p, $failEvents);
        }
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            $v = (string) ($f[$k] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $v .= $k === 'from' ? ' 00:00:00' : ' 23:59:59';
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $v)) {
                $where[] = 'ts ' . $op . ' ?';
                $p[] = $v;
            }
        }
        if (($f['ip'] ?? '') !== '') {
            $where[] = 'ip = ?';
            $p[] = (string) $f['ip'];
        }
        $w = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        // LIKE with the escapes above needs an explicit ESCAPE on every engine ('!' has
        // no special meaning in any SQL string literal, unlike the backslash).
        $w = str_replace('LIKE UPPER(?)', "LIKE UPPER(?) ESCAPE '!'", $w);

        $size = min(max($size, 1), 200);
        $offset = (max($page, 1) - 1) * $size;
        $total = self::count($w !== '' ? substr($w, 7) : '', $p);

        $old = $db->SetFetchMode(ADODB_FETCH_ASSOC);
        $rs = $db->SelectLimit(
            'SELECT id, ts, event, channel, username, user_id, ip, user_agent, reason FROM ' . self::table() . $w . ' ORDER BY ts DESC, id DESC',
            $size, $offset, $p
        );
        $rows = [];
        while ($rs && !$rs->EOF) {
            $rows[] = $rs->fields;
            $rs->MoveNext();
        }
        $db->SetFetchMode($old);
        return ['records' => $rows, 'results' => $total];
    }
}
