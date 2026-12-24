<?php

namespace Tests\Feature;

use App\Models\PriceAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PriceAlertTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private int $idr = 2000000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        Http::fake(fn () => Http::response(['solana' => ['idr' => $this->idr]]));
    }

    private function price(int $idr): void
    {
        $this->idr = $idr;
        Cache::flush(); // harga di-cache 5 menit
    }

    public function test_create_alert_with_validation(): void
    {
        $this->post(route('price-alerts.store', 'solana'), ['direction' => 'above', 'price' => 2500000])
            ->assertSessionHas('success', 'Peringatan dibuat: SOL naik ke Rp 2.500.000.');
        $this->assertSame(1, PriceAlert::count());

        $this->post(route('price-alerts.store', 'solana'), ['direction' => 'below', 'price' => 2100000])
            ->assertSessionHasErrors(['price' => 'Harga sekarang sudah Rp 2.000.000. Pilih target yang belum tercapai.']);
        $this->post(route('price-alerts.store', 'solana'), ['direction' => 'sideways', 'price' => 0])->assertSessionHasErrors(['direction', 'price']);
        $this->post(route('price-alerts.store', 'koin-palsu'), ['direction' => 'above', 'price' => 1])->assertNotFound();
        $this->assertSame(1, PriceAlert::count());
    }

    public function test_dashboard_shows_alert_once_price_is_reached(): void
    {
        $alert = PriceAlert::create(['coin' => 'solana', 'direction' => 'above', 'price' => 2500000]);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('sudah tercapai');
        $this->assertNull($alert->fresh()->triggered_at);

        $this->price(2600000);
        $this->get(route('dashboard'))->assertSee('SOL naik ke Rp 2.500.000')->assertSee('sudah tercapai');
        $this->assertNotNull($alert->fresh()->triggered_at);

        // Sekali kena tidak dicek lagi; ditutup = dihapus
        $this->delete(route('price-alerts.destroy', $alert))->assertSessionHas('success');
        $this->get(route('dashboard'))->assertDontSee('sudah tercapai');
    }

    public function test_scheduled_check_emails_verified_owner(): void
    {
        Mail::fake();
        $this->user->forceFill(['email' => 'budi@example.com', 'email_verified_at' => now()])->save();
        $alert = PriceAlert::create(['coin' => 'solana', 'direction' => 'below', 'price' => 1500000]);
        auth()->logout();

        $this->price(1400000);
        $this->artisan('sakuria:price-alerts')->expectsOutput('1 peringatan tercapai, 1 email dikirim.')->assertSuccessful();
        $this->assertNotNull($alert->fresh()->triggered_at);
        $this->artisan('sakuria:price-alerts')->expectsOutput('0 peringatan tercapai, 0 email dikirim.');
    }

    public function test_other_user_cannot_see_or_delete_alert(): void
    {
        $alert = PriceAlert::create(['coin' => 'solana', 'direction' => 'above', 'price' => 2500000, 'triggered_at' => now()]);

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->delete(route('price-alerts.destroy', $alert))->assertNotFound();
        $this->get(route('dashboard'))->assertDontSee('SOL naik ke');
        $this->get(route('crypto.coin', 'solana'))->assertOk()->assertDontSee('Rp 2.500.000');
    }
}
