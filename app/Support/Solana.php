<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/** Alat Solana tanpa SDK: base58, transaksi transfer SOL (format legacy), dan panggilan RPC. */
class Solana
{
    public const LAMPORTS_PER_SOL = '1000000000';
    /** Biaya dasar satu tanda tangan; dipakai untuk cek saldo sebelum menyiapkan transaksi */
    public const BASE_FEE_LAMPORTS = 5000;

    private const ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    /** Kunci publik 32 byte dari alamat (base58); null bila bukan alamat sah */
    public static function publicKey(string $address): ?string
    {
        if (! preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $address)) {
            return null;
        }
        $bytes = self::base58Decode($address);

        return strlen($bytes) === 32 ? $bytes : null;
    }

    public static function base58Decode(string $s): string
    {
        $n = '0';
        foreach (str_split($s) as $char) {
            $pos = strpos(self::ALPHABET, $char);
            if ($pos === false) {
                throw new \InvalidArgumentException('Bukan base58.');
            }
            $n = bcadd(bcmul($n, '58'), (string) $pos);
        }
        $bytes = '';
        while (bccomp($n, '0') > 0) {
            $bytes = chr((int) bcmod($n, '256')) . $bytes;
            $n = bcdiv($n, '256', 0);
        }

        return str_repeat("\0", strspn($s, '1')) . $bytes; // setiap '1' di depan = satu byte nol
    }

    public static function base58Encode(string $bytes): string
    {
        $n = '0';
        foreach (str_split($bytes) as $byte) {
            $n = bcadd(bcmul($n, '256'), (string) ord($byte));
        }
        $out = '';
        while (bccomp($n, '0') > 0) {
            $out = self::ALPHABET[(int) bcmod($n, '58')] . $out;
            $n = bcdiv($n, '58', 0);
        }

        return str_repeat('1', strspn($bytes, "\0")) . $out;
    }

    /** "0.5" SOL -> "500000000" lamport (string, tanpa pembulatan float) */
    public static function toLamports(string $sol): string
    {
        return bcmul($sol, self::LAMPORTS_PER_SOL, 0);
    }

    /**
     * Transaksi transfer SOL belum bertanda tangan: slot tanda tangan pengirim diisi nol,
     * ditandatangani & dikirim oleh wallet pengguna. Format pesan legacy Solana.
     */
    public static function transferTransaction(string $from, string $to, string $lamports, string $blockhash): string
    {
        $fromKey = self::publicKey($from);
        $toKey = self::publicKey($to);
        $hash = self::base58Decode($blockhash);
        if ($fromKey === null || $toKey === null || strlen($hash) !== 32 || $fromKey === $toKey) {
            throw new \InvalidArgumentException('Alamat atau blockhash tidak valid.');
        }
        if (bccomp($lamports, '0') <= 0 || bccomp($lamports, '18446744073709551615') > 0) {
            throw new \InvalidArgumentException('Jumlah lamport di luar batas.');
        }

        // Instruksi System Program "Transfer": u32 LE 2 + u64 LE lamport
        $data = pack('V', 2) . self::u64le($lamports);

        $message = chr(1) . chr(0) . chr(1)                         // header: 1 penanda tangan, 0 signed read-only, 1 unsigned read-only
            . chr(3) . $fromKey . $toKey . str_repeat("\0", 32)     // akun: pengirim, penerima, System Program (11111…)
            . $hash                                                  // recent blockhash
            . chr(1)                                                 // 1 instruksi
            . chr(2) . chr(2) . chr(0) . chr(1) . chr(strlen($data)) . $data; // program #2, akun [0,1], data

        return chr(1) . str_repeat("\0", 64) . $message;            // 1 slot tanda tangan, masih kosong
    }

    /** @throws \RuntimeException dengan kode error RPC (mis. -32015) atau status HTTP, dan pesan utuh */
    public static function rpc(string $url, string $method, array $params = []): mixed
    {
        $response = Http::timeout(8)->post($url, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
        $res = $response->json();
        if ($response->successful() && is_array($res) && array_key_exists('result', $res)) {
            return $res['result'];
        }

        $error = is_array($res) ? ($res['error'] ?? null) : null;
        throw new \RuntimeException("Solana RPC {$method}: " . ($error['message'] ?? 'HTTP ' . $response->status()), (int) ($error['code'] ?? $response->status()));
    }

    /** Beberapa panggilan dalam satu permintaan HTTP (JSON-RPC batch). Hasil urut sesuai $paramsList: ['result' => …] atau ['error' => …]. */
    public static function rpcBatch(string $url, string $method, array $paramsList): array
    {
        $paramsList = array_values($paramsList);
        $body = array_map(fn ($params, $i) => ['jsonrpc' => '2.0', 'id' => $i, 'method' => $method, 'params' => $params], $paramsList, array_keys($paramsList));
        $response = Http::timeout(15)->post($url, $body);
        $res = $response->json();
        if (! $response->successful() || ! is_array($res) || ! array_is_list($res)) {
            $error = is_array($res) ? ($res['error'] ?? null) : null;
            throw new \RuntimeException("Solana RPC {$method} (batch): " . ($error['message'] ?? 'HTTP ' . $response->status()), (int) ($error['code'] ?? $response->status()));
        }

        $byId = array_column($res, null, 'id');

        return array_map(fn ($i) => $byId[$i] ?? ['error' => ['code' => 0, 'message' => 'tidak ada jawaban']], array_keys($paramsList));
    }

    /** Satu transaksi (jsonParsed) atau null bila belum terlihat; versi transaksi baru ditangani otomatis */
    public static function getTransaction(string $url, string $signature): ?array
    {
        try {
            return self::rpc($url, 'getTransaction', [$signature, self::txOptions(0)]);
        } catch (\RuntimeException $e) {
            $version = $e->getCode() === -32015 ? self::suggestedVersion($e->getMessage()) : null;
            if ($version === null) {
                throw $e;
            }

            return self::rpc($url, 'getTransaction', [$signature, self::txOptions($version)]);
        }
    }

    /** Banyak transaksi sekaligus (batch): [signature => transaksi|null] */
    public static function getTransactions(string $url, array $signatures): array
    {
        $out = [];
        $todo = array_values($signatures);
        $version = 0;
        for ($attempt = 0; $todo && $attempt < 3; $attempt++) {
            $items = self::rpcBatch($url, 'getTransaction', array_map(fn ($sig) => [$sig, self::txOptions($version)], $todo));
            $retry = [];
            foreach ($todo as $i => $sig) {
                if (array_key_exists('result', $items[$i])) {
                    $out[$sig] = $items[$i]['result'];
                } elseif (($items[$i]['error']['code'] ?? null) === -32015 && ($v = self::suggestedVersion($items[$i]['error']['message'] ?? '')) !== null) {
                    $retry[] = $sig;
                    $version = max($version, $v);
                } else {
                    throw new \RuntimeException('Solana RPC getTransaction: ' . ($items[$i]['error']['message'] ?? 'tidak diketahui'), (int) ($items[$i]['error']['code'] ?? 0));
                }
            }
            $todo = $retry;
        }

        return $out;
    }

    private static function txOptions(int $version): array
    {
        return ['encoding' => 'jsonParsed', 'commitment' => 'confirmed', 'maxSupportedTransactionVersion' => $version];
    }

    /** RPC menolak versi transaksi yang lebih baru (-32015) sambil menyebut versi yang perlu diminta */
    private static function suggestedVersion(string $message): ?int
    {
        return preg_match('/maxSupportedTransactionVersion\D{1,6}(\d{1,2})/', $message, $m) ? (int) $m[1] : null;
    }

    private static function u64le(string $n): string
    {
        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= chr((int) bcmod($n, '256'));
            $n = bcdiv($n, '256', 0);
        }

        return $out;
    }
}
