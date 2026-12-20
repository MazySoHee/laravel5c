<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guide_lists_features_and_every_link_opens(): void
    {
        $this->get(route('guide'))->assertRedirect(route('login'));

        Http::fake(); // halaman Crypto dan Kirim SOL memanggil CoinGecko/RPC
        $this->actingAs(User::factory()->create());
        $html = $this->get(route('guide'))->assertOk()
            ->assertSee('Mencatat keuangan')->assertSee('Crypto &amp; Solana', false)->assertSee('Verifikasi dua langkah')
            ->getContent();

        // Setiap tautan fitur di panduan harus bisa dibuka (tidak 404/500)
        preg_match_all('#<a href="(http://[^"]+)" class="list-item">#', $html, $m);
        $this->assertGreaterThanOrEqual(15, count($m[1]));
        foreach ($m[1] as $url) {
            $status = $this->get(strtok($url, '#'))->baseResponse->getStatusCode();
            $this->assertContains($status, [200, 302], "{$url} memberi status {$status}");
        }
    }

    public function test_guide_is_linked_from_onboarding_and_profile(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertSee('Mulai pakai Sakuria')->assertSee(route('guide'));
        $this->get(route('profile'))->assertSee('Kenali Fitur Sakuria')->assertSee(route('guide'));
    }
}
