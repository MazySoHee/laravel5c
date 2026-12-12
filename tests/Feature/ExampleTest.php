<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    private function userWithCategories(): User
    {
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);

        return $user;
    }

    public function test_home_redirects_to_dashboard(): void
    {
        $this->actingAs($this->userWithCategories())
            ->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_new_user_onboarding_until_first_card_and_transaction(): void
    {
        $user = $this->userWithCategories();
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertSee('Mulai pakai Sakuria')->assertSee('0 dari 3 langkah selesai')
            ->assertDontSee('Verifikasi emailmu'); // tidak dobel dengan langkah email

        $account = \App\Models\Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 0]);
        $this->get(route('dashboard'))->assertSee('1 dari 3 langkah selesai');

        \App\Models\Transaction::create([
            'account_id' => $account->id, 'category_id' => Category::where('type', 'expense')->value('id'),
            'type' => 'expense', 'amount' => 10, 'transaction_date' => now()->toDateString(),
        ]);
        $this->get(route('dashboard'))->assertDontSee('Mulai pakai Sakuria')->assertSee('Tambahkan email');
    }

    public function test_guest_sees_landing_page_with_pwa_manifest(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Daftar Gratis')
            ->assertSee(route('register'))
            ->assertSee('manifest.webmanifest');

        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('Sakuria', $manifest['name']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }

    public function test_transaction_flow_keeps_balance_in_sync(): void
    {
        $user = $this->userWithCategories();
        $this->actingAs($user);
        $food = $user->categories()->where('name', 'Makan & Minum')->value('id');
        $salary = $user->categories()->where('name', 'Gaji')->value('id');

        $this->post(route('accounts.store'), ['name' => 'Dompet', 'type' => 'cash', 'balance' => 100000])
            ->assertRedirect(route('accounts.show', 1));
        $account = Account::firstOrFail();
        $this->assertSame($user->id, $account->user_id);

        $this->post(route('transactions.store'), [
            'account_id' => $account->id,
            'type' => 'expense',
            'category_id' => $food,
            'amount' => 25000,
            'transaction_date' => now()->toDateString(),
        ])->assertRedirect(route('transactions.index'));
        $this->assertEquals(75000, $account->fresh()->balance);

        // Kategori income tidak boleh dipakai untuk expense
        $this->post(route('transactions.store'), [
            'account_id' => $account->id, 'type' => 'expense', 'category_id' => $salary,
            'amount' => 1, 'transaction_date' => now()->toDateString(),
        ])->assertSessionHasErrors('category_id');

        $trx = Transaction::firstOrFail();
        foreach (['dashboard', 'accounts.index', 'accounts.create', 'transactions.index', 'transactions.create', 'profile', 'budgets.index', 'reports.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->get(route('accounts.edit', $account))->assertOk();
        $this->get(route('transactions.edit', $trx))->assertOk();

        // Tampilan mobile: nama user di Beranda, transaksi tampil sebagai item daftar
        $this->get(route('dashboard'))->assertSee($user->name)->assertSee('Makan &amp; Minum', false);
        $this->get(route('transactions.index'))->assertSee(route('transactions.edit', $trx));
        // Aksi cepat "Pemasukan" memilih tipe income di form
        $this->get(route('transactions.create', ['type' => 'income']))
            ->assertSee('id="type_income" value="income" checked', false);

        $this->delete(route('transactions.destroy', $trx));
        $this->assertEquals(100000, $account->fresh()->balance);
    }
}
