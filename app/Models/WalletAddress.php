<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Alamat wallet publik (Solana) yang saldonya dibaca langsung dari blockchain. Read-only. */
class WalletAddress extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'network', 'address', 'label'];

    /** Mint token SPL => id koin di CryptoHolding::COINS. Token lain diabaikan (tidak ada harganya). */
    public const SOLANA_TOKENS = [
        'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v' => 'usd-coin', // USDC
        'Es9vMFrzaCERmJfrF4H2FYD4KCoNpDvsPBvVnuoZp8Rr' => 'tether',   // USDT
    ];

    private const TOKEN_PROGRAM = 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA';

    /**
     * Isi wallet: ['at' => timestamp|null, 'coins' => [coin => jumlah (string)]].
     * Di-cache 5 menit per alamat; jika RPC gagal, pakai hasil terakhir yang berhasil.
     */
    public function balances(): array
    {
        $key = "wallet:{$this->network}:{$this->address}";

        return Cache::remember($key, 300, function () use ($key) {
            try {
                $balances = ['at' => now()->timestamp, 'coins' => $this->fetchSolana()];
                Cache::forever("{$key}:last", $balances);

                return $balances;
            } catch (\Throwable $e) {
                report($e);

                return Cache::get("{$key}:last", ['at' => null, 'coins' => []]);
            }
        });
    }

    /** Nilai Rupiah sekarang; null jika saldo belum pernah berhasil dibaca */
    public function value(array $prices): ?float
    {
        $balances = $this->balances();
        if ($balances['at'] === null) {
            return null;
        }

        return collect($balances['coins'])->sum(fn ($qty, $coin) => (float) $qty * (float) ($prices['idr'][$coin] ?? 0));
    }

    /** Alamat pendek untuk tampilan, mis. "7xKX…9fGh" */
    public function shortAddress(): string
    {
        return mb_substr($this->address, 0, 4) . '…' . mb_substr($this->address, -4);
    }

    /** Alamat Solana sah = base58 yang ter-decode tepat 32 byte (kunci publik ed25519) */
    public static function isValidSolanaAddress(string $address): bool
    {
        return self::solanaPublicKey($address) !== null;
    }

    /** Kunci publik 32 byte dari alamat Solana (base58); null bila bukan alamat sah */
    public static function solanaPublicKey(string $address): ?string
    {
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        if (! preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $address)) {
            return null;
        }

        $n = '0';
        foreach (str_split($address) as $char) {
            $n = bcadd(bcmul($n, '58'), (string) strpos($alphabet, $char));
        }
        $bytes = '';
        while (bccomp($n, '0') > 0) {
            $bytes = chr((int) bcmod($n, '256')) . $bytes;
            $n = bcdiv($n, '256', 0);
        }
        $bytes = str_repeat("\0", strspn($address, '1')) . $bytes; // setiap '1' di depan = satu byte nol

        return strlen($bytes) === 32 ? $bytes : null;
    }

    /** @return array<string, string> [coin => jumlah] */
    private function fetchSolana(): array
    {
        $lamports = $this->rpc('getBalance', [$this->address])['value'];
        $coins = ['solana' => bcdiv((string) $lamports, '1000000000', 9)];

        // shortcut: hanya program Token klasik; token Token-2022 belum dibaca. Tambah bila perlu token baru.
        $accounts = $this->rpc('getTokenAccountsByOwner', [$this->address, ['programId' => self::TOKEN_PROGRAM], ['encoding' => 'jsonParsed']])['value'];
        foreach ($accounts as $acc) {
            $info = $acc['account']['data']['parsed']['info'] ?? [];
            $coin = self::SOLANA_TOKENS[$info['mint'] ?? ''] ?? null;
            $amount = $info['tokenAmount']['uiAmountString'] ?? null;
            if ($coin && is_numeric($amount)) {
                $coins[$coin] = bcadd($coins[$coin] ?? '0', $amount, 9);
            }
        }

        return array_filter($coins, fn ($qty) => bccomp($qty, '0', 9) > 0);
    }

    private function rpc(string $method, array $params): array
    {
        $res = Http::timeout(5)->post(config('services.solana.rpc_url'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params])
            ->throw()->json();

        if (! isset($res['result'])) {
            throw new \RuntimeException("Solana RPC {$method}: " . json_encode($res['error'] ?? $res));
        }

        return $res['result'];
    }
}
