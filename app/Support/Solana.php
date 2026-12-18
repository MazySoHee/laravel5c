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
     * $memo (opsional) ditulis lewat Memo Program, ditandatangani pengirim.
     */
    public static function transferTransaction(string $from, string $to, string $lamports, string $blockhash, ?string $memo = null): string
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

        $memoKey = $memo === null ? '' : self::publicKey(self::MEMO_PROGRAM);
        $message = chr(1) . chr(0) . chr($memo === null ? 1 : 2)    // header: 1 penanda tangan, 0 signed read-only, sisanya unsigned read-only
            . chr($memo === null ? 3 : 4) . $fromKey . $toKey . str_repeat("\0", 32) . $memoKey // akun: pengirim, penerima, System Program (11111…), [Memo]
            . $hash                                                  // recent blockhash
            . chr($memo === null ? 1 : 2)                            // jumlah instruksi
            . chr(2) . chr(2) . chr(0) . chr(1) . chr(strlen($data)) . $data // program #2, akun [0,1], data
            . ($memo === null ? '' : chr(3) . chr(1) . chr(0) . self::shortVec(strlen($memo)) . $memo); // Memo (#3), ditandatangani akun #0

        return chr(1) . str_repeat("\0", 64) . $message;            // 1 slot tanda tangan, masih kosong
    }

    public const TOKEN_PROGRAM = 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA';
    public const ATA_PROGRAM = 'ATokenGPvbdGVxr1b2hvZbsiqW5xWH25efTNsLJA8knL';
    /** Memo Program v2: teks UTF-8 yang tersimpan permanen di transaksi */
    public const MEMO_PROGRAM = 'MemoSq4gqABAXKb96qnH8TysNcWxMyWCqXgDLGmfcHr';

    /** Token SPL yang bisa dikirim per jaringan: id koin => [mint, desimal]. USDT tidak punya mint resmi di devnet. */
    public const SEND_TOKENS = [
        'mainnet' => [
            'usd-coin' => ['EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v', 6],
            'tether'   => ['Es9vMFrzaCERmJfrF4H2FYD4KCoNpDvsPBvVnuoZp8Rr', 6],
        ],
        'devnet' => [
            'usd-coin' => ['4zMMC9srt5Ri5X14GAgXhaHii3GnPAEERYPJgZJDncDU', 6], // USDC devnet dari Circle (faucet.circle.com)
        ],
    ];

    /** Alamat akun token (ATA) milik $owner untuk $mint: PDA dari [owner, Token Program, mint] di program ATA */
    public static function associatedTokenAddress(string $owner, string $mint): string
    {
        $seeds = self::publicKey($owner) . self::publicKey(self::TOKEN_PROGRAM) . self::publicKey($mint);
        $program = self::publicKey(self::ATA_PROGRAM);
        for ($bump = 255; $bump >= 0; $bump--) {
            $hash = hash('sha256', $seeds . chr($bump) . $program . 'ProgramDerivedAddress', true);
            if (! self::isOnCurve($hash)) {
                return self::base58Encode($hash);
            }
        }
        throw new \RuntimeException('PDA tidak ditemukan.');
    }

    /** Apakah 32 byte ini titik ed25519 yang sah (bisa didekompresi)? PDA justru harus di luar kurva. */
    public static function isOnCurve(string $bytes): bool
    {
        $p = '57896044618658097711785492504343953926634992332820282019728792003956564819949'; // 2^255 - 19
        $d = '37095705934669439343138083508754565189542113879843219016388785533085940283555'; // -121665/121666 mod p
        $bytes[31] = chr(ord($bytes[31]) & 0x7f); // bit tertinggi = tanda x, bukan bagian y
        $y = '0';
        for ($i = 31; $i >= 0; $i--) {
            $y = bcadd(bcmul($y, '256', 0), (string) ord($bytes[$i]), 0);
        }
        $yy = bcmod(bcmul($y, $y, 0), $p, 0);
        $u = bcmod(bcadd($yy, bcsub($p, '1', 0), 0), $p, 0);   // y² - 1
        $v = bcmod(bcadd(bcmul($d, $yy, 0), '1', 0), $p, 0);   // d·y² + 1
        $x2 = bcmod(bcmul($u, bcpowmod($v, bcsub($p, '2', 0), $p, 0), 0), $p, 0);
        // x² harus residu kuadrat (kriteria Euler): x2^((p-1)/2) bernilai 0 atau 1
        $legendre = bcpowmod($x2, bcdiv(bcsub($p, '1', 0), '2', 0), $p, 0);

        return $legendre === '0' || $legendre === '1';
    }

    /**
     * Transaksi kirim token SPL belum bertanda tangan: buat ATA penerima bila belum ada (idempotent,
     * dibayar pengirim) lalu TransferChecked dari ATA pengirim. Format pesan legacy.
     */
    public static function tokenTransferTransaction(string $from, string $to, string $mint, string $amount, int $decimals, string $blockhash, ?string $memo = null): string
    {
        $fromKey = self::publicKey($from);
        $toKey = self::publicKey($to);
        $mintKey = self::publicKey($mint);
        $hash = self::base58Decode($blockhash);
        if ($fromKey === null || $toKey === null || $mintKey === null || strlen($hash) !== 32 || $fromKey === $toKey) {
            throw new \InvalidArgumentException('Alamat atau blockhash tidak valid.');
        }
        if (bccomp($amount, '0') <= 0 || bccomp($amount, '18446744073709551615') > 0) {
            throw new \InvalidArgumentException('Jumlah token di luar batas.');
        }

        $keys = $fromKey                                                   // 0 pengirim (penanda tangan, bayar biaya)
            . self::publicKey(self::associatedTokenAddress($from, $mint))  // 1 ATA pengirim (writable)
            . self::publicKey(self::associatedTokenAddress($to, $mint))    // 2 ATA penerima (writable)
            . $toKey . $mintKey . str_repeat("\0", 32)                     // 3 penerima, 4 mint, 5 System Program
            . self::publicKey(self::TOKEN_PROGRAM) . self::publicKey(self::ATA_PROGRAM) // 6, 7
            . ($memo === null ? '' : self::publicKey(self::MEMO_PROGRAM));  // 8 (bila ada memo)

        $transfer = chr(12) . self::u64le($amount) . chr($decimals);       // Token Program "TransferChecked"
        $message = chr(1) . chr(0) . chr($memo === null ? 5 : 6)           // 1 penanda tangan, akun read-only: 3–7 (+ Memo)
            . chr($memo === null ? 8 : 9) . $keys
            . $hash
            . chr($memo === null ? 2 : 3)
            . chr(7) . chr(6) . chr(0) . chr(2) . chr(3) . chr(4) . chr(5) . chr(6) . chr(1) . chr(1) // ATA "CreateIdempotent"
            . chr(6) . chr(4) . chr(1) . chr(4) . chr(2) . chr(0) . chr(strlen($transfer)) . $transfer
            . ($memo === null ? '' : chr(8) . chr(1) . chr(0) . self::shortVec(strlen($memo)) . $memo);

        return chr(1) . str_repeat("\0", 64) . $message;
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

    /** Panjang "compact-u16" Solana: 7 bit per byte, bit tertinggi = masih ada lanjutan */
    private static function shortVec(int $n): string
    {
        $out = '';
        do {
            $byte = $n & 0x7f;
            $n >>= 7;
            $out .= chr($n ? $byte | 0x80 : $byte);
        } while ($n);

        return $out;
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
