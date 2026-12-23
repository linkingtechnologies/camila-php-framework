<?php
/**
 * Short numeric codes derived from a text, e.g. from the name of an organization.
 *
 * A code is an HMAC of the text keyed with a secret of the installation: the same
 * text always gives the same code here, and the code cannot be computed from the
 * text without the secret. Codes are not guaranteed to be unique, but a collision
 * is very unlikely with eight digits and a few hundred texts.
 *
 * The secret is in KEY_FILE, in the var folder, created on first use. Keep it with
 * the database: without it every code changes.
 */
class CamilaCode
{
    const KEY_FILE = 'code.key';

    /**
     * @param string $context what the text is (e.g. "organization"): equal texts
     *                        of different kinds get different codes
     * @param int    $digits  length of the code, from 4 to 12
     */
    public static function numeric(string $text, string $context, int $digits = 8): int
    {
        if ($digits < 4 || $digits > 12) {
            throw new InvalidArgumentException('A numeric code has from 4 to 12 digits');
        }
        // capitals and extra spaces do not change the code
        $text = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $text) ?? $text), 'UTF-8');
        $min  = 10 ** ($digits - 1);
        $hash = hash_hmac('sha256', $context . "\0" . $text, self::secret());

        return $min + hexdec(substr($hash, 0, 12)) % ($min * 9);
    }

    public static function keyFile(): string
    {
        return rtrim(CAMILA_VAR_ROOTDIR, '/\\') . '/' . self::KEY_FILE;
    }

    private static function secret(): string
    {
        $file = self::keyFile();
        if (!is_file($file)) {
            $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (file_put_contents($tmp, bin2hex(random_bytes(32)) . "\n") !== false) {
                @chmod($tmp, 0600);
                // link() fails if the target exists: two first uses at the same
                // time cannot replace each other's secret. Fall back to rename
                // where links are not supported, after checking again.
                @link($tmp, $file) || (!is_file($file) && @rename($tmp, $file));
                @unlink($tmp);
            }
        }
        $secret = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if ($secret === '') {
            // no code is better than a code anyone can compute
            throw new RuntimeException('Cannot create or read ' . self::KEY_FILE . ' in the var folder');
        }
        return $secret;
    }
}
