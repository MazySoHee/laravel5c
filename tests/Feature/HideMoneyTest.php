<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Penyamaran nominal berjalan di browser; di sini cukup pastikan tombol dan skripnya ada di setiap halaman */
class HideMoneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_toggle_is_available_on_every_logged_in_page(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['dashboard', 'transactions.index', 'accounts.index', 'calendar.index', 'networth.index', 'reports.index', 'search'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('data-money-toggle', false)->assertSee('uangku-hide-money', false);
        }
    }

    public function test_guest_pages_have_no_toggle(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('data-money-toggle', false);
    }
}
