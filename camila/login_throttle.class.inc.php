<?php
/* This File is part of Camila PHP Framework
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
 * Stops password guessing: after too many wrong passwords, further attempts are
 * refused for a while, the right password included.
 * Specification: specs/auth/login-throttle.md.
 *
 * Failures are counted for a name from an address (so that nobody can lock a
 * user out from somewhere else) and, with a higher limit, for an address alone.
 *
 * A database error never stops a login: it only leaves it unprotected.
 */
class CamilaLoginThrottle
{
    const TABLE = 'camila_login_throttle';

    const MAX_FAILS = 10;          // CAMILA_LOGIN_MAX_FAILS, 0 turns the check off
    const ADDRESS_FACTOR = 5;      // an address alone: five times as many
    const LOCK_SECS = 900;         // counted from the last failure

    private static $tableChecked = false;

    public static function maxFails(): int
    {
        return defined('CAMILA_LOGIN_MAX_FAILS') ? max(0, (int) CAMILA_LOGIN_MAX_FAILS) : self::MAX_FAILS;
    }

    public static function table(): string
    {
        return CAMILA_APPLICATION_PREFIX . self::TABLE;
    }

    /** Unix time until which this name is refused from this address, or null. */
    public static function lockedUntil(string $username): ?int
    {
        $max = self::maxFails();
        if ($max === 0) {
            return null;
        }
        $until = 0;
        $limits = array(self::key($username) => $max, self::key(null) => $max * self::ADDRESS_FACTOR);
        foreach ($limits as $key => $limit) {
            $row = self::row($key);
            if ($row && $row[0] >= $limit) {
                $until = max($until, $row[1] + self::LOCK_SECS);
            }
        }
        return $until > time() ? $until : null;
    }

    /** Counts a wrong password. */
    public static function failed(string $username): void
    {
        if (self::maxFails() === 0 || !self::ensureTable()) {
            return;
        }
        global $_CAMILA;
        try {
            $db = $_CAMILA['db'];
            $now = time();
            // a quiet quarter of an hour starts the count again
            $db->Execute('DELETE FROM ' . self::table() . ' WHERE last_fail <= ?', array($now - self::LOCK_SECS));
            foreach (array(self::key($username), self::key(null)) as $key) {
                if (self::row($key)) {
                    $db->Execute('UPDATE ' . self::table() . ' SET fails = fails + 1, last_fail = ? WHERE id = ?', array($now, $key));
                } else {
                    $db->Execute('INSERT INTO ' . self::table() . ' (id, fails, last_fail) VALUES (?, 1, ?)', array($key, $now));
                }
            }
        } catch (\Throwable $e) {
        }
    }

    /** The right password: the count of this name starts again, the one of the address stays. */
    public static function succeeded(string $username): void
    {
        global $_CAMILA;
        try {
            if (self::row(self::key($username))) {
                $_CAMILA['db']->Execute('DELETE FROM ' . self::table() . ' WHERE id = ?', array(self::key($username)));
            }
        } catch (\Throwable $e) {
        }
    }

    private static function key(?string $username): string
    {
        $address = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $name = $username === null ? '' : 'user ' . (function_exists('mb_strtolower')
            ? mb_strtolower(trim($username), 'UTF-8') : strtolower(trim($username)));
        return hash('sha256', $address . "\n" . $name);
    }

    /** array(fails, last_fail), or null. */
    private static function row(string $key): ?array
    {
        global $_CAMILA;
        try {
            if (!self::ensureTable()) {
                return null;
            }
            $rs = $_CAMILA['db']->Execute('SELECT fails, last_fail FROM ' . self::table() . ' WHERE id = ?', array($key));
            if (!$rs || $rs->EOF) {
                return null;
            }
            // by name or by position: the connection can fetch either way, or both
            $fields = array_change_key_case($rs->fields);
            return array((int) ($fields['fails'] ?? $fields[0]), (int) ($fields['last_fail'] ?? $fields[1]));
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Creates the table on first use (never drops). */
    private static function ensureTable(): bool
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
}
