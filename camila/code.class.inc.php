<?php
/**
 * Short numeric codes derived from a text, e.g. from the name of an organization.
 *
 * A code is an HMAC of the text: the same text always gives the same code. Codes are not
 * guaranteed to be unique, but a collision is very unlikely with eight digits and a few
 * hundred texts.
 *
 * The HMAC key is DEFAULT_KEY, the same in every installation, so that two of them agree on
 * the codes without copying anything. It is public like the rest of this file: anybody who
 * knows a text can compute its code. For codes that cannot be computed, put a secret of your
 * own in KEY_FILE, in the var folder, by hand, and copy it to every installation that must
 * agree on them. It is never created by the framework.
 */
class CamilaCode
{
    const KEY_FILE = 'code.key';

    // never change it: every printed code would stop matching
    const DEFAULT_KEY = 'camila-framework-default-code-key';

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
        if (!file_exists($file)) {
            return self::DEFAULT_KEY;
        }
        $secret = trim((string) @file_get_contents($file));
        if ($secret === '') {
            // falling back to the public key would give codes anyone can compute
            throw new RuntimeException(self::KEY_FILE . ' in the var folder is empty or cannot be read');
        }
        return $secret;
    }
}
