<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi WebAuthn (sidik jari / Face ID / Windows Hello) tanpa library.
 * Pendaftaran memakai attestation "none" dan kunci publik SPKI dari browser
 * (response.getPublicKey()), jadi tidak perlu membaca CBOR. Yang diverifikasi:
 * challenge sekali pakai, origin, hash rpId, flag UP+UV, dan tanda tangan ES256/RS256.
 */
class WebAuthn
{
    /** Algoritma COSE yang didukung: ES256 dan RS256 */
    public const ALGORITHMS = [-7, -257];

    private const CHALLENGE_TTL = 120;

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64u(string $text): string
    {
        $bin = base64_decode(strtr($text, '-_', '+/'), true);
        if ($bin === false) {
            self::fail('Data biometrik rusak.');
        }

        return $bin;
    }

    /** Challenge acak, disimpan di sesi per tujuan, berlaku 2 menit dan hanya sekali */
    public static function challenge(Request $request, string $purpose): string
    {
        $challenge = self::b64u(random_bytes(32));
        $request->session()->put("webauthn.$purpose", [$challenge, now()->timestamp]);

        return $challenge;
    }

    /**
     * Periksa clientDataJSON dan authenticatorData; kembalikan [flags, signCount, sisa authData].
     */
    public static function verify(Request $request, string $purpose, string $type, string $clientDataJson, string $authData): array
    {
        [$expected, $issuedAt] = $request->session()->pull("webauthn.$purpose", [null, 0]);
        if (! $expected || now()->timestamp - $issuedAt > self::CHALLENGE_TTL) {
            self::fail('Waktu verifikasi habis. Coba lagi.');
        }

        $client = json_decode($clientDataJson, true);
        if (! is_array($client) || ($client['type'] ?? null) !== $type
            || ! hash_equals($expected, (string) ($client['challenge'] ?? ''))
            || ($client['origin'] ?? null) !== $request->getSchemeAndHttpHost()) {
            self::fail('Verifikasi biometrik tidak cocok dengan permintaan ini.');
        }

        if (strlen($authData) < 37 || ! hash_equals(hash('sha256', $request->getHost(), true), substr($authData, 0, 32))) {
            self::fail('Verifikasi biometrik untuk situs lain ditolak.');
        }
        $flags = ord($authData[32]);
        // UP = pengguna hadir, UV = sidik jari/wajah/PIN perangkat benar-benar diperiksa
        if (($flags & 0x01) === 0 || ($flags & 0x04) === 0) {
            self::fail('Perangkat tidak memeriksa sidik jari atau wajah. Coba lagi.');
        }

        return [$flags, unpack('N', substr($authData, 33, 4))[1], substr($authData, 37)];
    }

    /** Ambil credential ID dari attested credential data (flag AT) saat pendaftaran */
    public static function attestedCredentialId(int $flags, string $rest): string
    {
        if (($flags & 0x40) === 0 || strlen($rest) < 18) {
            self::fail('Perangkat tidak mengirim kunci baru.');
        }
        $length = unpack('n', substr($rest, 16, 2))[1];

        return substr($rest, 18, $length);
    }

    /** Ubah kunci publik SPKI (DER) dari browser menjadi PEM yang dipahami OpenSSL */
    public static function pem(string $spki): string
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        $type = $key ? openssl_pkey_get_details($key)['type'] : null;
        if (! in_array($type, [OPENSSL_KEYTYPE_EC, OPENSSL_KEYTYPE_RSA], true)) {
            self::fail('Jenis kunci perangkat tidak didukung.');
        }

        return $pem;
    }

    public static function signatureValid(string $pem, string $authData, string $clientDataJson, string $signature): bool
    {
        return openssl_verify($authData.hash('sha256', $clientDataJson, true), $signature, $pem, OPENSSL_ALGO_SHA256) === 1;
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['biometric' => $message]);
    }
}
