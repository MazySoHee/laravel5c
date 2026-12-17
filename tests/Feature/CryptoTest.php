<?php

namespace Tests\Feature;

use App\Models\CryptoHolding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CryptoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->actingAs(User::factory()->create());
    }

    public function test_holding_is_valued_with_live_price_and_profit(): void
    {
        Http::fake(['api.coingecko.com/*' => Http::response(['bitcoin' => ['idr' => 1_000_000_000], 'ethereum' => ['idr' => 50_000_000]])]);

        $this->post(route('crypto.store'), ['coin' => 'bitcoin', 'quantity' => '0.005', 'cost_basis' => '4000000', 'note' => 'Indodax'])
            ->assertRedirect(route('crypto.index'));

        // 0,005 BTC x Rp 1 M = Rp 5 jt; modal 4 jt -> untung 1 jt (25%)
        $this->get(route('crypto.index'))->assertOk()
            ->assertSee('Rp 5.000.000')->assertSee('+Rp 1.000.000')->assertSee('25,0%')->assertSee('0,005 BTC');
        $this->get(route('dashboard'))->assertOk()->assertSee('Aset Crypto');

        // Harga di-cache: halaman kedua tidak memanggil CoinGecko lagi
        Http::assertSentCount(2); // 1 harga + 1 daftar pasar
    }

    public function test_last_known_price_is_used_when_coingecko_fails(): void
    {
        Http::fake(['api.coingecko.com/*' => Http::sequence()
            ->push(['bitcoin' => ['idr' => 1_000_000_000]])
            ->push('error', 500)]);
        CryptoHolding::create(['coin' => 'bitcoin', 'quantity' => 1]);

        $this->get(route('crypto.index'))->assertSee('Rp 1.000.000.000');
        Cache::forget('crypto-prices'); // cache 5 menit habis
        $this->get(route('crypto.index'))->assertOk()->assertSee('Rp 1.000.000.000');
    }

    public function test_page_still_works_without_any_price(): void
    {
        Http::fake(['api.coingecko.com/*' => Http::response('error', 500)]);
        CryptoHolding::create(['coin' => 'solana', 'quantity' => 2]);

        $this->get(route('crypto.index'))->assertOk()->assertSee('Harga belum ada');
    }

    public function test_rejects_unknown_coin_and_zero_quantity(): void
    {
        $this->post(route('crypto.store'), ['coin' => 'scamcoin', 'quantity' => '0'])
            ->assertSessionHasErrors(['coin', 'quantity']);
        $this->assertSame(0, CryptoHolding::count());
    }

    public function test_cannot_touch_other_users_holding(): void
    {
        $mine = CryptoHolding::create(['coin' => 'bitcoin', 'quantity' => 1]);
        $this->actingAs(User::factory()->create());

        $this->get(route('crypto.edit', $mine))->assertNotFound();
        $this->delete(route('crypto.destroy', $mine))->assertNotFound();
    }
}
