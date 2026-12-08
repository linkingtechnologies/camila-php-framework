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
 * Multi-factor authentication: TOTP (RFC 6238) and recovery codes.
 * Spec: camila/specs/auth/mfa/design.md.
 *
 * PHP built-ins only: hash_hmac, random_bytes, openssl (AES-256-GCM),
 * password_hash. The QR code comes from lib/qrcode, rendered here as SVG so
 * the secret never touches the disk or another server.
 *
 * Used by the login (login_mfa.php), the user page (views/cf_mfa.inc.php),
 * the user-management API and the CLI.
 */
class CamilaMfa
{
    const TABLE = 'camila_mfa';

    const PERIOD       = 30;   // seconds per TOTP step
    const DIGITS       = 6;
    const SECRET_BYTES = 20;   // 160 bits, RFC 4226 recommendation
    const MAX_WINDOW   = 4;    // ± steps, hard limit on CAMILA_MFA_WINDOW

    const RECOVERY_COUNT    = 10;
    const RECOVERY_LENGTH   = 8;
    // No confusable pairs (B/8, I/1, O/0, S/5, Z/2, V/U, 6/G): codes are read
    // from paper and typed by hand.
    const RECOVERY_ALPHABET = 'ACDEFGHJKLMNPQRTUWXY3479';
    const RECOVERY_LOW      = 3;   // at or below this, the user is told to regenerate

    const PAGE = 'cf_mfa.php';     // user page (§6)

    const MAX_FAILS = 10;      // wrong codes before a lock (§4.4)
    const LOCK_BASE = 900;     // first lock: 15 minutes, doubling each time
    const LOCK_MAX  = 86400;   // capped at 24 hours

    const KEY_FILE    = 'mfa.key';
    const KEY_BYTES   = 32;
    const CIPHER      = 'aes-256-gcm';
    const ENC_VERSION = 'v1';

    private static $tableChecked = false;

    // =========================================================================
    // Configuration
    // =========================================================================

    public static function isEnabled(): bool
    {
        return defined('CAMILA_MFA_ENABLED') && (bool) CAMILA_MFA_ENABLED;
    }

    /** ± steps accepted around the current one; default 1, at most MAX_WINDOW. */
    public static function window(): int
    {
        $w = defined('CAMILA_MFA_WINDOW') ? (int) CAMILA_MFA_WINDOW : 1;
        return max(0, min(self::MAX_WINDOW, $w));
    }

    public static function issuer(): string
    {
        if (defined('CAMILA_MFA_ISSUER') && (string) CAMILA_MFA_ISSUER !== '') {
            return (string) CAMILA_MFA_ISSUER;
        }
        return defined('CAMILA_APPLICATION_NAME') ? (string) CAMILA_APPLICATION_NAME : 'Camila';
    }

    /** Groups that must use MFA. Default: the admin group. */
    public static function requiredGroups(): array
    {
        $raw = defined('CAMILA_MFA_REQUIRED_GROUPS') ? (string) CAMILA_MFA_REQUIRED_GROUPS
            : (defined('CAMILA_ADM_USER_GROUP') ? (string) CAMILA_ADM_USER_GROUP : '');
        return array_values(array_filter(array_map('trim', explode(',', $raw)), 'strlen'));
    }

    /** True if the user's group must use MFA. An empty grp is the admin group. */
    public static function isRequired(array $user): bool
    {
        $grp = (string) ($user['grp'] ?? '');
        if ($grp === '' && defined('CAMILA_ADM_USER_GROUP')) {
            $grp = (string) CAMILA_ADM_USER_GROUP;
        }
        return in_array($grp, self::requiredGroups(), true);
    }

    // =========================================================================
    // TOTP (RFC 6238 over RFC 4226)
    // =========================================================================

    public static function generateSecret(): string
    {
        return random_bytes(self::SECRET_BYTES);
    }

    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /** The code of one step, for a raw (binary) secret. */
    public static function totp(string $secret, int $step): string
    {
        $mac = hash_hmac('sha1', pack('J', $step), $secret, true);
        $o = ord($mac[19]) & 0x0F;
        $n = (unpack('N', substr($mac, $o, 4))[1] & 0x7FFFFFFF) % (10 ** self::DIGITS);
        return str_pad((string) $n, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * The step whose code matches, or null. Steps not greater than $lastStep
     * are not accepted (replay guard). Every step of the window is computed
     * and compared, whatever matched.
     */
    public static function matchStep(string $secret, string $code, int $lastStep, ?int $time = null): ?int
    {
        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $code)) {
            return null;
        }
        $now = self::step($time);
        $w = self::window();
        $match = null;
        for ($s = $now - $w; $s <= $now + $w; $s++) {
            if (hash_equals(self::totp($secret, $s), $code) && $s > $lastStep && $match === null) {
                $match = $s;
            }
        }
        return $match;
    }

    // =========================================================================
    // Base32 (RFC 4648, no padding)
    // =========================================================================

    const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        }
        return $bin === '' ? '' : $out;
    }

    /** Decodes base32, ignoring case, spaces, hyphens and padding; null if invalid. */
    public static function base32Decode(string $s): ?string
    {
        $s = strtoupper(preg_replace('/[\s\-=]/', '', $s));
        if ($s === '' || strspn($s, self::B32) !== strlen($s)) {
            return null;
        }
        $bits = '';
        foreach (str_split($s) as $c) {
            $bits .= str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    /** The base32 key in groups of four, for manual entry. */
    public static function formatKey(string $secret): string
    {
        return trim(chunk_split(self::base32Encode($secret), 4, ' '));
    }

    // =========================================================================
    // Enrollment: otpauth URI and QR code
    // =========================================================================

    public static function otpauthUri(string $username, string $secret): string
    {
        $issuer = self::issuer();
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($username)
            . '?secret=' . self::base32Encode($secret)
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::PERIOD;
    }

    /**
     * QR code of $text as an inline SVG, built from lib/qrcode's matrix. No
     * PNG file and no header() call: the secret stays in memory.
     */
    public static function qrSvg(string $text, int $pixels = 220): string
    {
        $lib = (defined('CAMILA_LIB_DIR') ? rtrim(CAMILA_LIB_DIR, '/\\') : dirname(__DIR__) . '/lib') . '/qrcode/qrcode.class.php';
        require_once($lib);
        $qr = new QRcode($text, 'M');
        // The library exposes its matrix only through its own renderers.
        [$final, $size] = Closure::bind(function () {
            return [$this->final, $this->qr_size];
        }, $qr, QRcode::class)();

        $path = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if (!empty($final[$x + $y * $size + 1])) {
                    $path .= 'M' . $x . ' ' . $y . 'h1v1h-1z';
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" width="' . $pixels
            . '" height="' . $pixels . '" shape-rendering="crispEdges" role="img" aria-label="QR code">'
            . '<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
    }

    // =========================================================================
    // Encryption of the secret at rest (§5.2)
    // =========================================================================

    public static function keyFile(): string
    {
        return rtrim(CAMILA_VAR_ROOTDIR, '/\\') . '/' . self::KEY_FILE;
    }

    public static function hasKey(): bool
    {
        return is_file(self::keyFile());
    }

    /** Creates the key file if missing; never overwrites. True if a key exists afterwards. */
    public static function initKey(): bool
    {
        $file = self::keyFile();
        if (is_file($file)) {
            return true;
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, base64_encode(random_bytes(self::KEY_BYTES)) . "\n") === false) {
            return false;
        }
        @chmod($tmp, 0600);
        // link() fails if the target exists: two concurrent inits cannot
        // replace each other's key. Fall back to rename where links are not
        // supported, after checking again.
        $ok = @link($tmp, $file) || (!is_file($file) && @rename($tmp, $file));
        @unlink($tmp);
        return $ok || is_file($file);
    }

    private static function key(): ?string
    {
        $file = self::keyFile();
        if (!is_file($file)) {
            return null;
        }
        $key = base64_decode(trim((string) file_get_contents($file)), true);
        return ($key !== false && strlen($key) === self::KEY_BYTES) ? $key : null;
    }

    /** "v1:" + base64(iv ‖ tag ‖ ciphertext), bound to the user id. */
    public static function encryptSecret(string $secret, int $userId): ?string
    {
        $key = self::key();
        if ($key === null) {
            return null;
        }
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($secret, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, (string) $userId, 16);
        return $ct === false ? null : self::ENC_VERSION . ':' . base64_encode($iv . $tag . $ct);
    }

    /** The raw secret, or null if the key is missing or the data does not authenticate. */
    public static function decryptSecret(string $enc, int $userId): ?string
    {
        $key = self::key();
        if ($key === null || strpos($enc, self::ENC_VERSION . ':') !== 0) {
            return null;
        }
        $raw = base64_decode(substr($enc, strlen(self::ENC_VERSION) + 1), true);
        if ($raw === false || strlen($raw) < 12 + 16 + 1) {
            return null;
        }
        $pt = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), (string) $userId);
        return $pt === false ? null : $pt;
    }

    // =========================================================================
    // Recovery codes (§5.3)
    // =========================================================================

    /** [plain codes "XXXX-XXXX" to show once, password_hash values to store]. */
    public static function generateRecoveryCodes(): array
    {
        $plain = [];
        $hashes = [];
        $n = strlen(self::RECOVERY_ALPHABET);
        for ($i = 0; $i < self::RECOVERY_COUNT; $i++) {
            $c = '';
            for ($j = 0; $j < self::RECOVERY_LENGTH; $j++) {
                $c .= self::RECOVERY_ALPHABET[random_int(0, $n - 1)];
            }
            $plain[] = substr($c, 0, 4) . '-' . substr($c, 4);
            $hashes[] = password_hash($c, PASSWORD_DEFAULT);
        }
        return [$plain, $hashes];
    }

    /** Uppercased, without hyphens and spaces; null if it cannot be a recovery code. */
    public static function normalizeRecovery(string $input): ?string
    {
        $c = strtoupper(preg_replace('/[\s\-]/', '', $input));
        return (strlen($c) === self::RECOVERY_LENGTH && strspn($c, self::RECOVERY_ALPHABET) === strlen($c)) ? $c : null;
    }

    // =========================================================================
    // Storage
    // =========================================================================

    public static function table(): string
    {
        return CAMILA_APPLICATION_PREFIX . self::TABLE;
    }

    /** Creates the table on first use (never drops). */
    public static function ensureTable(): bool
    {
        global $_CAMILA;
        if (self::$tableChecked) {
            return true;
        }
        $db = $_CAMILA['db'];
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

    public static function getRow(int $userId): ?array
    {
        if (!self::ensureTable()) {
            return null;
        }
        return self::fetchRow('SELECT * FROM ' . self::table() . ' WHERE user_id = ?', [$userId]);
    }

    public static function isEnrolled(int $userId): bool
    {
        $r = self::getRow($userId);
        return $r !== null && (string) $r['secret_enc'] !== '' && !self::isEmpty($r['enabled_at']);
    }

    /**
     * Saves a confirmed enrollment: the secret, the step of the confirming
     * code (so that code cannot be used again to log in) and the recovery
     * code hashes. Replaces any previous enrollment of the user.
     */
    public static function saveEnrollment(int $userId, string $secret, int $confirmedStep, array $recoveryHashes): bool
    {
        global $_CAMILA;
        $enc = self::encryptSecret($secret, $userId);
        if ($enc === null || !self::ensureTable()) {
            return false;
        }
        $db = $_CAMILA['db'];
        $db->Execute('DELETE FROM ' . self::table() . ' WHERE user_id = ?', [$userId]);
        $ok = $db->Execute('INSERT INTO ' . self::table()
            . ' (user_id, secret_enc, enabled_at, last_step, failed_count, lock_count, recovery) VALUES (?, ?, ?, ?, 0, 0, ?)',
            [$userId, $enc, self::now(), $confirmedStep, json_encode(array_values($recoveryHashes))]);
        return $ok !== false;
    }

    /** Replaces the recovery codes; returns the new plain codes, or null. */
    public static function regenerateRecoveryCodes(int $userId): ?array
    {
        global $_CAMILA;
        if (!self::isEnrolled($userId)) {
            return null;
        }
        [$plain, $hashes] = self::generateRecoveryCodes();
        $_CAMILA['db']->Execute('UPDATE ' . self::table() . ' SET recovery = ? WHERE user_id = ?', [json_encode($hashes), $userId]);
        return $plain;
    }

    /** Ids of the enrolled users; empty if the table does not exist yet (never creates it). */
    public static function enrolledUserIds(): array
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        if (!in_array(strtolower(self::table()), array_map('strtolower', (array) $db->MetaTables('TABLES')), true)) {
            return [];
        }
        $ids = [];
        $rs = $db->Execute('SELECT user_id FROM ' . self::table() . " WHERE secret_enc IS NOT NULL AND secret_enc <> '' AND enabled_at IS NOT NULL");
        if ($rs) {
            while (!$rs->EOF) {
                $ids[(int) reset($rs->fields)] = true;
                $rs->MoveNext();
            }
            if (isset($rs->_queryID) && $rs->_queryID instanceof \SQLite3Result) {
                $rs->_queryID->finalize();
            }
            $rs->Close();
            $db->_queryID = false;
        }
        return $ids;
    }

    /** The user turns MFA off from their page: the row goes, the session stays. */
    public static function disable(int $userId): void
    {
        global $_CAMILA;
        if (self::ensureTable()) {
            $_CAMILA['db']->Execute('DELETE FROM ' . self::table() . ' WHERE user_id = ?', [$userId]);
        }
    }

    /**
     * Registers the user page (§6) in the pages tables of an existing app:
     * new apps get it from tables/camila_pages*.csv. Adds only what is missing.
     */
    public static function ensurePage(): bool
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        if (self::fetchRow('SELECT url FROM ' . CAMILA_TABLE_PAGES . ' WHERE url = ?', [self::PAGE]) === null) {
            $ok = $db->Execute('INSERT INTO ' . CAMILA_TABLE_PAGES
                . ' (url, active, visible, label_order, title_attributes, title_color, title_boxcolor, level, filter, parent, login, dos_threshold, help)'
                . " VALUES (?, 'yes', 'no', 100, 41, 'red', '#FFFF80', 10, '', '', 1, 0, '')", [self::PAGE]);
            if ($ok === false) {
                return false;
            }
        }
        foreach (['it' => ['Verifica in due passaggi', 'VERIFICA IN DUE PASSAGGI'],
                  'en' => ['Two-step verification', 'TWO-STEP VERIFICATION']] as $lang => $t) {
            if (self::fetchRow('SELECT page_url FROM ' . CAMILA_TABLE_PLANG . ' WHERE page_url = ? AND lang = ?', [self::PAGE, $lang]) === null) {
                $ok = $db->Execute('INSERT INTO ' . CAMILA_TABLE_PLANG . ' (page_url, lang, full_title, short_title) VALUES (?, ?, ?, ?)',
                    [self::PAGE, $lang, $t[0], $t[1]]);
                if ($ok === false) {
                    return false;
                }
            }
        }
        return true;
    }

    /** Removes the user's MFA and unbinds their session (admin reset, §7). */
    public static function reset(int $userId): void
    {
        global $_CAMILA;
        if (self::ensureTable()) {
            $_CAMILA['db']->Execute('DELETE FROM ' . self::table() . ' WHERE user_id = ?', [$userId]);
        }
        $_CAMILA['db']->Execute('UPDATE ' . CAMILA_TABLE_USERS . " SET session_id = '' WHERE id = ?", [$userId]);
    }

    // =========================================================================
    // Verification with limits (§4.4)
    // =========================================================================

    /**
     * Checks a TOTP or recovery code for an enrolled user and records the
     * outcome. Returns ['ok' => bool, 'reason' => ?string, 'method' => ?string,
     * 'locked_until' => ?int (Unix time), 'recovery_left' => ?int].
     * Reasons: not_enrolled, locked, key_error, invalid.
     * With $allowRecovery false only a TOTP code passes: the user page asks
     * for one before removing the factor or replacing the recovery codes.
     */
    public static function verify(int $userId, string $input, ?int $time = null, bool $allowRecovery = true): array
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $T = self::table();
        $out = ['ok' => false, 'reason' => null, 'method' => null, 'locked_until' => null, 'recovery_left' => null];

        $row = self::getRow($userId);
        if ($row === null || (string) $row['secret_enc'] === '' || self::isEmpty($row['enabled_at'])) {
            $out['reason'] = 'not_enrolled';
            return $out;
        }
        $now = $time ?? time();

        // During a lock nothing is accepted, a correct code included.
        $lockedUntil = self::parseTime($row['locked_until']);
        if ($lockedUntil !== false && $lockedUntil > $now) {
            $out['reason'] = 'locked';
            $out['locked_until'] = $lockedUntil;
            return $out;
        }

        $code = preg_replace('/\s/', '', $input);
        if (preg_match('/^\d{' . self::DIGITS . '}$/', $code)) {
            $secret = self::decryptSecret((string) $row['secret_enc'], $userId);
            if ($secret === null) {
                // Never a bypass: a missing or wrong key means no login.
                $out['reason'] = 'key_error';
                return $out;
            }
            $step = self::matchStep($secret, $code, (int) $row['last_step'], $now);
            if ($step !== null) {
                // Conditional update: of two concurrent uses of one code, one wins.
                $db->Execute('UPDATE ' . $T . ' SET last_step = ?, failed_count = 0, lock_count = 0, locked_until = NULL, last_used = ?'
                    . ' WHERE user_id = ? AND last_step < ?', [$step, self::now(0, $now), $userId, $step]);
                if ((int) $db->Affected_Rows() === 1) {
                    $out['ok'] = true;
                    $out['method'] = 'totp';
                    return $out;
                }
            }
        } elseif ($allowRecovery && ($rc = self::normalizeRecovery($code)) !== null) {
            $stored = (string) ($row['recovery'] ?? '');
            $hashes = json_decode($stored, true);
            $hashes = is_array($hashes) ? array_values($hashes) : [];
            foreach ($hashes as $i => $h) {
                if (is_string($h) && password_verify($rc, $h)) {
                    unset($hashes[$i]);
                    $hashes = array_values($hashes);
                    // Compare-and-swap on the stored list: a code is spent once.
                    $db->Execute('UPDATE ' . $T . ' SET recovery = ?, failed_count = 0, lock_count = 0, locked_until = NULL, last_used = ?'
                        . ' WHERE user_id = ? AND recovery = ?', [json_encode($hashes), self::now(0, $now), $userId, $stored]);
                    if ((int) $db->Affected_Rows() === 1) {
                        $out['ok'] = true;
                        $out['method'] = 'recovery';
                        $out['recovery_left'] = count($hashes);
                        return $out;
                    }
                    break;
                }
            }
        }

        self::recordFailure($row, $now);
        $out['reason'] = 'invalid';
        $after = self::getRow($userId);
        $lu = $after ? self::parseTime($after['locked_until']) : false;
        if ($lu !== false && $lu > $now) {
            $out['locked_until'] = $lu;
        }
        return $out;
    }

    /** failed_count++; at MAX_FAILS a lock of LOCK_BASE × 2^lock_count, capped. */
    private static function recordFailure(array $row, int $now): void
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $fails = (int) $row['failed_count'] + 1;
        if ($fails >= self::MAX_FAILS) {
            $locks = (int) $row['lock_count'];
            $secs = (int) min(self::LOCK_MAX, self::LOCK_BASE * (2 ** min($locks, 16)));
            $db->Execute('UPDATE ' . self::table() . ' SET failed_count = 0, lock_count = ?, locked_until = ? WHERE user_id = ?',
                [$locks + 1, self::now($secs, $now), (int) $row['user_id']]);
        } else {
            $db->Execute('UPDATE ' . self::table() . ' SET failed_count = failed_count + 1 WHERE user_id = ?', [(int) $row['user_id']]);
        }
    }

    public static function recoveryLeft(int $userId): int
    {
        $r = self::getRow($userId);
        $h = $r ? json_decode((string) $r['recovery'], true) : null;
        return is_array($h) ? count($h) : 0;
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /** UTC timestamp string, like the OAuth tables. */
    public static function now(int $offset = 0, ?int $time = null): string
    {
        return gmdate('Y-m-d H:i:s', ($time ?? time()) + $offset);
    }

    /** Unix time of a stored UTC timestamp, or false. */
    public static function parseTime($v)
    {
        return self::isEmpty($v) ? false : strtotime((string) $v . ' UTC');
    }

    public static function isEmpty($v): bool
    {
        return $v === null || $v === '' || $v === false;
    }

    /**
     * One row, with the result finalized: the ADOdb sqlite3 driver keeps the
     * read lock otherwise (see CamilaOAuth::fetchRow).
     */
    public static function fetchRow(string $sql, array $params): ?array
    {
        global $_CAMILA;
        $db = $_CAMILA['db'];
        $rs = $db->Execute($sql, $params);
        $row = ($rs && !$rs->EOF) ? $rs->fields : null;
        if ($rs) {
            if (isset($rs->_queryID) && $rs->_queryID instanceof \SQLite3Result) {
                $rs->_queryID->finalize();
            }
            $rs->Close();
            $db->_queryID = false;
        }
        return (is_array($row) && !empty($row)) ? $row : null;
    }
}
