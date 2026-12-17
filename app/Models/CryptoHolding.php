<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Aset crypto: jumlah koin, dinilai dalam Rupiah dengan harga pasar. Tidak memengaruhi saldo kartu. */
class CryptoHolding extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'coin', 'quantity', 'cost_basis', 'note'];

    protected $casts = [
        'quantity'   => 'decimal:10',
        'cost_basis' => 'decimal:2',
    ];

    /** id CoinGecko => [simbol, nama]. Daftar tetap: hanya id ini yang pernah dikirim ke CoinGecko. */
    public const COINS = [
        'bitcoin'           => ['BTC', 'Bitcoin'],
        'ethereum'          => ['ETH', 'Ethereum'],
        'tether'            => ['USDT', 'Tether'],
        'binancecoin'       => ['BNB', 'BNB'],
        'solana'            => ['SOL', 'Solana'],
        'ripple'            => ['XRP', 'XRP'],
        'usd-coin'          => ['USDC', 'USD Coin'],
        'dogecoin'          => ['DOGE', 'Dogecoin'],
        'cardano'           => ['ADA', 'Cardano'],
        'tron'              => ['TRX', 'TRON'],
        'the-open-network'  => ['TON', 'Toncoin'],
        'shiba-inu'         => ['SHIB', 'Shiba Inu'],
    ];

    private const PRICE_URL = 'https://api.coingecko.com/api/v3/simple/price';

    /**
     * Harga semua koin dalam Rupiah: ['at' => timestamp|null, 'idr' => [coin => harga]].
     * Satu permintaan untuk semua pengguna, di-cache 5 menit. Jika CoinGecko gagal, pakai harga terakhir yang berhasil.
     */
    public static function prices(): array
    {
        return Cache::remember('crypto-prices', 300, function () {
            try {
                $res = Http::timeout(5)->get(self::PRICE_URL, ['ids' => implode(',', array_keys(self::COINS)), 'vs_currencies' => 'idr'])->throw();
                $idr = collect($res->json())->map(fn ($p) => $p['idr'] ?? null)->filter(fn ($p) => is_numeric($p))->all();
                if ($idr) {
                    $prices = ['at' => now()->timestamp, 'idr' => $idr];
                    Cache::forever('crypto-prices-last', $prices);

                    return $prices;
                }
            } catch (\Throwable $e) {
                report($e);
            }

            return Cache::get('crypto-prices-last', ['at' => null, 'idr' => []]);
        });
    }

    /**
     * Total crypto pengguna: aset catatan manual + wallet Solana.
     * ['count' => jumlah aset & wallet, 'value' => Rupiah]; harga hanya diambil bila ada isinya.
     */
    public static function portfolio(): array
    {
        $holdings = static::all();
        $wallets = WalletAddress::all();
        $count = $holdings->count() + $wallets->count();
        $prices = $count ? static::prices() : ['at' => null, 'idr' => []];

        return [
            'count' => $count,
            'value' => $holdings->sum(fn ($h) => $h->value($prices) ?? 0) + $wallets->sum(fn ($w) => $w->value($prices) ?? 0),
        ];
    }

    public function symbol(): string
    {
        return self::COINS[$this->coin][0] ?? strtoupper($this->coin);
    }

    public function coinName(): string
    {
        return self::COINS[$this->coin][1] ?? $this->coin;
    }

    /** Nilai Rupiah sekarang; null jika harga belum pernah didapat */
    public function value(array $prices): ?float
    {
        $price = $prices['idr'][$this->coin] ?? null;

        return $price === null ? null : (float) $this->quantity * (float) $price;
    }

    /** Untung/rugi dalam Rupiah; null tanpa modal atau tanpa harga */
    public function profit(array $prices): ?float
    {
        $value = $this->value($prices);

        return $value === null || $this->cost_basis === null ? null : $value - (float) $this->cost_basis;
    }
}
