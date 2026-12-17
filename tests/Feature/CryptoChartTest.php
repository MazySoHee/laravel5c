<?php

namespace Tests\Feature;

use App\Models\CryptoHolding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CryptoChartTest extends TestCase
{
    use RefreshDatabase;

    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->actingAs(User::factory()->create());

        Http::fake(function (Request $req) {
            if ($this->down) {
                return Http::response('down', 503);
            }
            $t = fn ($i) => 1_700_000_000_000 + $i * 1_800_000;

            return match (true) {
                // 1 hari candle 30 menit: 48; 30 hari candle 4 jam: 180
                str_contains($req->url(), '/ohlc') => Http::response(array_map(fn ($i) => [$t($i), 100 + $i, 110 + $i, 90 + $i, 105 + $i], range(0, $req['days'] == 1 ? 47 : 179))),
                str_contains($req->url(), '/market_chart') => Http::response(['prices' => array_map(fn ($i) => [$t($i), 2_000_000 + $i], range(0, 287))]),
                str_contains($req->url(), '/coins/markets') => Http::response([
                    ['id' => 'bitcoin', 'current_price' => 1_500_000_000, 'price_change_percentage_7d_in_currency' => -5.6, 'sparkline_in_7d' => ['price' => range(1, 168)]],
                    ['id' => 'pepe-coin', 'current_price' => 1, 'sparkline_in_7d' => ['price' => [1, 2]]], // tidak di daftar: diabaikan
                ]),
                default => Http::response(['bitcoin' => ['idr' => 1_500_000_000]]),
            };
        });
    }

    public function test_candles_are_merged_and_lines_thinned(): void
    {
        $candles = $this->getJson(route('crypto.chart', 'solana'))->assertOk()->json('points'); // bawaan: 1 hari, candle
        $this->assertCount(48, $candles);
        $this->assertSame([1_700_000_000_000, 100, 110, 90, 105], $candles[0]);

        // 180 candle digabung per 3: buka dari yang pertama, tertinggi/terendah dari semua, tutup dari yang terakhir
        $month = $this->getJson(route('crypto.chart', ['solana', 'days' => 30]))->json('points');
        $this->assertCount(60, $month);
        $this->assertSame([1_700_000_000_000, 100, 112, 90, 107], $month[0]);

        $line = $this->getJson(route('crypto.chart', ['solana', 'days' => 1, 'type' => 'line']))->json('points');
        $this->assertLessThanOrEqual(121, count($line));
        $this->assertSame(2_000_287, end($line)[1]); // titik terakhir selalu ikut
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.coingecko.com/api/v3/coins/solana/ohlc?vs_currency=idr&days=1');
    }

    public function test_falls_back_to_last_good_data(): void
    {
        $points = $this->getJson(route('crypto.chart', 'solana'))->json('points');
        $this->down = true;
        Cache::forget('crypto-chart:solana:1:candle');
        $this->assertSame($points, $this->getJson(route('crypto.chart', 'solana'))->json('points'));
        $this->assertSame([], $this->getJson(route('crypto.chart', ['bitcoin', 'days' => 7]))->assertOk()->json('points'));
    }

    public function test_only_known_coins_and_options(): void
    {
        $this->getJson(route('crypto.chart', 'pepe-coin'))->assertNotFound();
        $this->get(route('crypto.coin', 'pepe-coin'))->assertNotFound();
        $this->getJson(route('crypto.chart', ['solana', 'days' => 14]))->assertUnprocessable();
        $this->getJson(route('crypto.chart', ['solana', 'type' => 'bar']))->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_market_list_and_coin_page(): void
    {
        $this->get(route('crypto.index'))->assertOk()->assertDontSee('Harga Pasar');

        CryptoHolding::create(['coin' => 'bitcoin', 'quantity' => '0.01']);
        CryptoHolding::create(['coin' => 'bitcoin', 'quantity' => '0.02']);
        $this->assertSame(['bitcoin'], array_keys(CryptoHolding::markets()));
        $this->assertCount(43, CryptoHolding::markets()['bitcoin']['spark']); // 42 berjarak rata + titik terakhir

        $this->get(route('crypto.index'))->assertOk()
            ->assertSee('Harga Pasar')->assertSee(route('crypto.coin', 'bitcoin'))
            ->assertSee('icons/coins/bitcoin.svg')->assertSee('−5,60%', false)->assertSee('class="spark is-down"', false);

        $this->get(route('crypto.coin', 'bitcoin'))->assertOk()
            ->assertSee('Rp 1.500.000.000')->assertSee('0,03 BTC')->assertSee('Rp 45.000.000')
            ->assertSee('data-chart-url="' . route('crypto.chart', '__COIN__') . '" data-coin="bitcoin"', false);

        // Form tambah/ubah: chart koin terpilih ikut tampil, tiap pilihan membawa simbol & namanya
        $this->get(route('crypto.create'))->assertOk()
            ->assertSee('Harga Bitcoin (BTC)')->assertSee('data-coin="bitcoin"', false)
            ->assertSee('data-symbol="SOL" data-name="Solana"', false);
        $this->get(route('crypto.edit', CryptoHolding::first()))->assertOk()->assertSee('data-coin="bitcoin"', false);
        $this->assertSame(1, substr_count($this->get(route('crypto.create'))->getContent(), 'window.sakuriaCoinChart ='));

        // Koin tanpa file logo: huruf awal; koin yang tidak dipunya: ajakan mencatat
        $this->get(route('crypto.coin', 'shiba-inu'))->assertOk()->assertSee('coin-logo-fallback', false)->assertSee('Kamu belum punya SHIB');
    }
}
