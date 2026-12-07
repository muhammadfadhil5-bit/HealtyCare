<?php

namespace App\Core\Security;

/** TOTP RFC 6238 (HMAC-SHA1, 30 detik, 6 digit) — kompatibel dengan Google Authenticator/Authy. */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function code(string $secret, ?int $time = null, int $digits = 6): string
    {
        $hash = hash_hmac('sha1', pack('J', intdiv($time ?? time(), 30)), self::base32Decode($secret), true);
        $o = ord($hash[19]) & 0x0f;
        $v = ((ord($hash[$o]) & 0x7f) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);

        return str_pad((string) ($v % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /** Toleransi ±1 langkah (30 detik) untuk selisih jam. */
    public static function verify(string $secret, string $code, ?int $time = null): bool
    {
        $time ??= time();
        foreach ([-1, 0, 1] as $step) {
            if (hash_equals(self::code($secret, $time + $step * 30), preg_replace('/\s+/', '', $code))) {
                return true;
            }
        }

        return false;
    }

    public static function uri(string $secret, string $account, string $issuer = 'Healthcare ERP'): string
    {
        return 'otpauth://totp/'.rawurlencode("$issuer:$account").'?secret='.$secret.'&issuer='.rawurlencode($issuer);
    }

    public static function base32Encode(string $bin): string
    {
        $bits = '';
        foreach (str_split($bin) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $s): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($s, '='))) as $c) {
            $p = strpos(self::ALPHABET, $c);
            if ($p !== false) {
                $bits .= str_pad(decbin($p), 5, '0', STR_PAD_LEFT);
            }
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
