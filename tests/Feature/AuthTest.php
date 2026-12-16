<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk();
        $this->get(route('register'))->assertOk();
    }

    public function test_register_creates_user_with_hashed_pin_and_default_categories(): void
    {
        $this->post(route('register'), [
            'name' => 'Budi', 'phone' => '081111111111', 'email' => 'budi@example.com', 'pin' => '246810', 'pin_confirmation' => '246810',
        ])->assertRedirect(route('dashboard'));

        $user = User::where('phone', '081111111111')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame('246810', $user->password);
        $this->assertTrue(Hash::check('246810', $user->password));
        $this->assertSame(count(Category::DEFAULTS), $user->categories()->count());
        $this->assertSame('budi@example.com', $user->email);
    }

    public function test_register_rejects_bad_input(): void
    {
        $this->post(route('register'), [
            'name' => 'Budi', 'phone' => '12345', 'email' => 'bukan-email', 'pin' => '12ab', 'pin_confirmation' => '9999',
        ])->assertSessionHasErrors(['phone', 'email', 'pin']);
        $this->assertGuest();
    }

    public function test_login_with_pin(): void
    {
        $user = User::factory()->create(['phone' => '082222222222']); // PIN 123456

        $this->post(route('login'), ['phone' => '082222222222', 'pin' => '000000'])
            ->assertSessionHasErrors('pin');
        $this->assertGuest();

        $this->post(route('login'), ['phone' => '082222222222', 'pin' => '123456'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create(['phone' => '083333333333']);
        foreach (range(1, 5) as $_) {
            $this->post(route('login'), ['phone' => '083333333333', 'pin' => '000000']);
        }
        $this->post(route('login'), ['phone' => '083333333333', 'pin' => '123456'])->assertStatus(429);
    }

    public function test_phone_is_locked_after_five_wrong_pins_even_across_ips(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // simulasikan banyak IP
        \Illuminate\Support\Facades\Mail::fake();
        $user = User::factory()->create(['phone' => '084444444444']);

        foreach (range(1, 5) as $_) {
            $this->post(route('login'), ['phone' => '084444444444', 'pin' => '000000']);
        }

        // PIN benar pun ditolak selama terkunci
        $this->post(route('login'), ['phone' => '084444444444', 'pin' => '123456'])
            ->assertSessionHasErrors(['pin' => 'Terlalu banyak PIN salah. Coba lagi dalam 15 menit.']);
        $this->assertGuest();

        $this->travel(16)->minutes();
        $this->post(route('login'), ['phone' => '084444444444', 'pin' => '123456'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_idle_session_asks_for_pin_again(): void
    {
        $user = User::factory()->create(); // PIN 123456
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $this->travel(11)->minutes();
        $this->get(route('reports.index'))->assertRedirect(route('lock'));
        $this->post(route('transfers.store'), [])->assertRedirect(route('lock')); // POST pun tertahan
        $this->get(route('lock'))->assertOk()->assertSee($user->name);

        $this->post(route('lock.unlock'), ['pin' => '000000'])->assertSessionHasErrors('pin');
        $this->get(route('dashboard'))->assertRedirect(route('lock'));

        $this->post(route('lock.unlock'), ['pin' => '123456'])->assertRedirect(route('dashboard')); // kembali ke halaman terakhir yang dibuka
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_lock_screen_logs_out_after_too_many_wrong_pins(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        \Illuminate\Support\Facades\Mail::fake();
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['pin_locked' => true]);

        foreach (range(1, 4) as $_) {
            $this->post(route('lock.unlock'), ['pin' => '000000'])->assertSessionHasErrors('pin');
        }
        $this->post(route('lock.unlock'), ['pin' => '000000'])->assertRedirect(route('login'));
        $this->assertGuest();

        // Kuota dipakai bersama login: PIN benar tetap ditolak selama terkunci
        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456'])->assertSessionHasErrors('pin');
        $this->assertGuest();
    }

    public function test_data_export_contains_only_own_data(): void
    {
        $bob = User::factory()->create();
        $this->actingAs($bob);
        Account::create(['name' => 'Rahasia Bob', 'type' => 'bank', 'balance' => 999]);

        $alice = User::factory()->create(['name' => 'Alice']);
        $alice->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($alice);
        $account = Account::create(['name' => 'Dompet Alice', 'type' => 'cash', 'balance' => 50]);
        Transaction::create([
            'account_id' => $account->id, 'category_id' => Category::where('type', 'expense')->value('id'),
            'type' => 'expense', 'amount' => 10, 'transaction_date' => now()->toDateString(), 'receipt_path' => 'receipts/x.jpg',
        ]);

        $json = $this->get(route('account.export'))->assertOk()->streamedContent();
        $data = json_decode($json, true);

        $this->assertSame('Alice', $data['profile']['name']);
        $this->assertSame(['Dompet Alice'], array_column($data['accounts'], 'name'));
        $this->assertCount(1, $data['transactions']);
        $this->assertTrue($data['transactions'][0]['has_receipt']);
        $this->assertStringNotContainsString('Rahasia Bob', $json);
        $this->assertStringNotContainsString('receipts/', $json);
        $this->assertStringNotContainsString('password', $json);
    }

    public function test_service_worker_and_offline_page_exist(): void
    {
        // File statis di public/, dilayani web server (bukan route Laravel)
        $this->assertFileExists(public_path('sw.js'));
        $this->assertStringContainsString('/offline.html', file_get_contents(public_path('sw.js')));
        $this->assertFileExists(public_path('offline.html'));
        $this->get(route('login'))->assertSee("register('/sw.js')", false);
    }

    public function test_terms_page_shows_contact_email(): void
    {
        config(['app.contact_email' => 'halo@sakuria.test']);
        $this->get(route('terms'))->assertOk()->assertSee('halo@sakuria.test');
        $this->get(route('privacy'))->assertOk()->assertSee('halo@sakuria.test');
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_users_cannot_see_or_use_each_others_data(): void
    {
        $alice = User::factory()->create();
        $alice->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($alice);
        $account = Account::create(['name' => 'Rahasia Alice', 'type' => 'bank', 'balance' => 500]);
        $category = Category::where('type', 'expense')->firstOrFail();
        $trx = Transaction::create([
            'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense',
            'amount' => 10, 'transaction_date' => now()->toDateString(),
        ]);

        $bob = User::factory()->create();
        $bob->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($bob);

        $this->get(route('accounts.index'))->assertOk()->assertDontSee('Rahasia Alice');
        $this->get(route('accounts.edit', $account->id))->assertNotFound();
        $this->delete(route('accounts.destroy', $account->id))->assertNotFound();
        $this->get(route('transactions.edit', $trx->id))->assertNotFound();
        $this->delete(route('transactions.destroy', $trx->id))->assertNotFound();

        // Bob tidak boleh mencatat transaksi ke akun / kategori milik Alice
        $this->post(route('transactions.store'), [
            'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense',
            'amount' => 10, 'transaction_date' => now()->toDateString(),
        ])->assertSessionHasErrors(['account_id', 'category_id']);

        $this->assertEquals(500, Account::withoutGlobalScopes()->find($account->id)->balance);
    }
}
