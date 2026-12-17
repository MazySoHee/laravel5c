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
     * Daftar pasar semua koin dalam satu permintaan: [coin => ['price', 'change' (% 7 hari), 'spark' (harga 7 hari)]].
     * Di-cache 5 menit; jika CoinGecko gagal, pakai data terakhir yang berhasil.
     */
    public static function markets(): array
    {
        return self::cachedFetch('crypto-markets', 300, function () {
            $res = Http::timeout(5)->get('https://api.coingecko.com/api/v3/coins/markets', [
                'vs_currency' => 'idr', 'ids' => implode(',', array_keys(self::COINS)), 'sparkline' => 'true', 'price_change_percentage' => '7d',
            ])->throw();

            return collect($res->json())
                ->filter(fn ($c) => isset(self::COINS[$c['id'] ?? '']) && is_numeric($c['current_price'] ?? null))
                ->mapWithKeys(fn ($c) => [$c['id'] => [
                    'price'  => (float) $c['current_price'],
                    'change' => is_numeric($c['price_change_percentage_7d_in_currency'] ?? null) ? (float) $c['price_change_percentage_7d_in_currency'] : null,
                    'spark'  => self::thin(array_values(array_filter($c['sparkline_in_7d']['price'] ?? [], 'is_numeric')), 42),
                ]])->all();
        });
    }

    /**
     * Data chart satu koin. line: [[ms, harga], ...] maks. ~120 titik; candle: [[ms, open, high, low, close], ...] maks. 60 candle.
     * Di-cache (5 menit untuk 1 hari, 30 menit selain itu); jika CoinGecko gagal, pakai data terakhir (atau []).
     */
    public static function chartData(string $coin, int $days, string $type): array
    {
        return self::cachedFetch("crypto-chart:{$coin}:{$days}:{$type}", $days === 1 ? 300 : 1800, function () use ($coin, $days, $type) {
            $url = "https://api.coingecko.com/api/v3/coins/{$coin}/" . ($type === 'candle' ? 'ohlc' : 'market_chart');
            $res = Http::timeout(5)->get($url, ['vs_currency' => 'idr', 'days' => $days])->throw();
            $rows = $type === 'candle' ? $res->json() : $res->json('prices');
            $width = $type === 'candle' ? 5 : 2;
            $rows = array_values(array_filter(is_array($rows) ? $rows : [], fn ($r) => is_array($r) && count($r) === $width && count(array_filter($r, 'is_numeric')) === $width));

            if ($type === 'line') {
                return self::thin($rows, 120);
            }

            // Gabungkan candle berurutan agar maks. 60 (tetap terbaca di layar HP)
            return array_map(fn ($g) => [$g[0][0], $g[0][1], max(array_column($g, 2)), min(array_column($g, 3)), end($g)[4]], array_chunk($rows, (int) max(1, ceil(count($rows) / 60))));
        });
    }

    /** Ambil sebanyak-banyaknya $max titik dengan jarak rata; titik terakhir selalu ikut */
    private static function thin(array $points, int $max): array
    {
        $step = (int) max(1, ceil(count($points) / $max));

        return array_values(array_filter($points, fn ($p, $i) => $i % $step === 0 || $i === count($points) - 1, ARRAY_FILTER_USE_BOTH));
    }

    /** Cache::remember + cadangan data terakhir yang berhasil bila sumbernya gagal atau kosong */
    private static function cachedFetch(string $key, int $ttl, callable $fetch): array
    {
        return Cache::remember($key, $ttl, function () use ($key, $fetch) {
            try {
                if ($data = $fetch()) {
                    Cache::forever("{$key}:last", $data);

                    return $data;
                }
            } catch (\Throwable $e) {
                report($e);
            }

            return Cache::get("{$key}:last", []);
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
