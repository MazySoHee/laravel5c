<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Support\Solana;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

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

    public function movements(): HasMany
    {
        return $this->hasMany(WalletMovement::class);
    }

    /**
     * Ambil transaksi baru wallet ini dari blockchain dan simpan keluar/masuk koinnya.
     * Paling sering sekali per 5 menit per wallet. Diproses dari yang terlama dalam kelompok kecil:
     * RPC publik menghitung tiap isi batch sebagai satu permintaan, jadi bila kena batas (429) kemajuan
     * disimpan dan sinkronisasi berikutnya melanjutkan. Mengembalikan false bila belum semua termuat.
     */
    public function syncMovements(): bool
    {
        if (! Cache::add("wallet-sync:{$this->id}", true, 300)) {
            return true;
        }

        $url = config('services.solana.rpc_url');
        // shortcut: maks. 25 transaksi terbaru per sinkronisasi; jika lebih dari 25 transaksi baru dalam 5 menit,
        // yang lebih lama terlewat. Cukup untuk wallet pribadi; tambah paginasi `before` bila perlu.
        $options = ['limit' => 25, 'commitment' => 'confirmed'] + ($this->last_signature ? ['until' => $this->last_signature] : []);
        $signatures = [];
        $done = 0;
        try {
            $signatures = array_reverse(array_column(Solana::rpc($url, 'getSignaturesForAddress', [$this->address, $options]), 'signature'));
            foreach (array_chunk($signatures, 5) as $n => $chunk) {
                if ($n > 0) {
                    usleep(300_000); // beri jeda agar tidak kena batas RPC publik
                }
                $txs = Solana::getTransactions($url, $chunk);
                foreach ($chunk as $signature) { // urut waktu, agar last_signature selalu maju
                    if (($tx = $txs[$signature] ?? null) !== null) {
                        $this->storeMovements($signature, $tx);
                    }
                    $this->forceFill(['last_signature' => $signature])->save();
                    $done++;
                }
            }
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    private function storeMovements(string $signature, array $tx): void
    {
        foreach (self::movementsIn($tx, $this->address) as $coin => $amount) {
            WalletMovement::withoutGlobalScope('owner')->firstOrCreate(
                ['wallet_address_id' => $this->id, 'signature' => $signature, 'coin' => $coin],
                [
                    'user_id'     => $this->user_id,
                    'amount'      => $amount,
                    'failed'      => ($tx['meta']['err'] ?? null) !== null,
                    'occurred_at' => isset($tx['blockTime']) ? Carbon::createFromTimestamp($tx['blockTime']) : now(),
                ]
            );
        }
    }

    /**
     * Selisih saldo alamat ini dalam satu transaksi (jsonParsed): [coin => jumlah bertanda].
     * SOL dari pre/postBalances (biaya jaringan ikut terhitung), USDC/USDT dari pre/postTokenBalances.
     *
     * @return array<string, string>
     */
    public static function movementsIn(array $tx, string $address): array
    {
        $keys = array_map(fn ($k) => is_array($k) ? $k['pubkey'] : $k, $tx['transaction']['message']['accountKeys'] ?? []);
        $moves = [];

        $i = array_search($address, $keys, true);
        if ($i !== false) {
            $lamports = (int) ($tx['meta']['postBalances'][$i] ?? 0) - (int) ($tx['meta']['preBalances'][$i] ?? 0);
            $moves['solana'] = bcdiv((string) $lamports, Solana::LAMPORTS_PER_SOL, 9);
        }

        foreach (['preTokenBalances' => '-1', 'postTokenBalances' => '1'] as $field => $sign) {
            foreach ($tx['meta'][$field] ?? [] as $tb) {
                $coin = self::SOLANA_TOKENS[$tb['mint'] ?? ''] ?? null;
                $amount = $tb['uiTokenAmount']['uiAmountString'] ?? null;
                if ($coin && ($tb['owner'] ?? null) === $address && is_numeric($amount)) {
                    $moves[$coin] = bcadd($moves[$coin] ?? '0', bcmul($amount, $sign, 9), 9);
                }
            }
        }

        return array_filter($moves, fn ($amount) => bccomp($amount, '0', 9) !== 0);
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
        return Solana::publicKey($address);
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
        return Solana::rpc(config('services.solana.rpc_url'), $method, $params);
    }
}
