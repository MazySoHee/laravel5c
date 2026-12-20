<?php

namespace App\Support;

/** Kode sekali pakai berbasis waktu (RFC 6238): 6 digit, berganti tiap 30 detik, cocok dengan Google Authenticator */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    /** Rahasia baru 160 bit dalam base32 (32 karakter) */
    public static function secret(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(20)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($chunk) => self::ALPHABET[bindec($chunk)], str_split($bits, 5)));
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** Langkah waktu yang cocok (toleransi ±30 detik untuk jam HP yang meleset), atau null */
    public static function verify(string $secret, string $code): ?int
    {
        $now = intdiv(now()->timestamp, self::PERIOD);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** Tautan yang dibaca aplikasi authenticator (lewat QR atau diketuk di HP) */
    public static function uri(string $secret, string $account): string
    {
        return 'otpauth://totp/'.rawurlencode('Sakuria:'.$account).'?'.http_build_query(['secret' => $secret, 'issuer' => 'Sakuria']);
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper($secret)) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($byte) => chr(bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    }
}
