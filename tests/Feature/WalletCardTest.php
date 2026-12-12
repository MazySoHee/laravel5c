<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
    }

    public function test_card_color_defaults_by_type_and_is_validated(): void
    {
        $this->post(route('accounts.store'), ['name' => 'BCA', 'type' => 'bank', 'balance' => 0]);
        $this->assertSame('ocean', Account::where('name', 'BCA')->value('color'));

        $this->post(route('accounts.store'), ['name' => 'Jajan', 'type' => 'cash', 'balance' => 0, 'color' => 'berry']);
        $this->assertSame('berry', Account::where('name', 'Jajan')->value('color'));

        $this->post(route('accounts.store'), ['name' => 'X', 'type' => 'cash', 'balance' => 0, 'color' => 'red;background:url(x)'])
            ->assertSessionHasErrors('color');

        // Warna tampil sebagai gradasi kartu di Beranda & daftar akun
        $this->get(route('dashboard'))->assertSee('--c1: #BE185D', false);
        $this->get(route('accounts.index'))->assertSee('class="wcard"', false);
    }

    public function test_account_detail_month_summary(): void
    {
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
        $cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 0]);
        $cat = fn ($name) => Category::where('name', $name)->value('id');
        $tx = fn ($type, $category, $amount, $date) => Transaction::create([
            'account_id' => $bank->id, 'category_id' => $cat($category), 'type' => $type,
            'amount' => $amount, 'transaction_date' => $date,
        ]);

        // Saldo sekarang = 1.000.000 (awal bulan) + 500.000 gaji - 200.000 makan - 100.000 transfer keluar
        $bank->update(['balance' => 1200000]);
        $tx('income', 'Gaji', 500000, now()->startOfMonth()->toDateString());
        $tx('expense', 'Makan & Minum', 200000, now()->toDateString());
        $tx('expense', 'Makan & Minum', 999999, now()->subMonth()->toDateString()); // bulan lalu: tidak dihitung
        Transfer::create(['from_account_id' => $bank->id, 'to_account_id' => $cash->id, 'amount' => 100000, 'transfer_date' => now()->toDateString()]);

        $summary = $bank->monthSummary();
        $this->assertEquals(1000000, $summary['start']);
        $this->assertEquals(500000, $summary['in']);
        $this->assertEquals(300000, $summary['out']);
        $this->assertSame(20, $summary['usedPct']); // 300rb dari 1,5jt

        $this->get(route('accounts.show', $bank))->assertOk()
            ->assertSeeInOrder(['Awal bulan', 'Rp 1.000.000', 'Masuk bulan ini', 'Rp 500.000', 'Keluar bulan ini', 'Rp 300.000']);
        $this->assertEquals(100000, $cash->monthSummary()['in']);
    }

    public function test_editing_balance_records_adjustment_transaction(): void
    {
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 1000000, 'color' => 'ocean']);
        $form = fn ($balance) => ['name' => 'Bank BRI', 'type' => 'bank', 'balance' => $balance, 'color' => 'ocean'];

        $this->put(route('accounts.update', $bank), $form(1250000))->assertRedirect(route('accounts.show', $bank));
        $bank->refresh();
        $this->assertEquals(1250000, $bank->balance);
        $this->assertSame('Bank BRI', $bank->name);
        $adj = Transaction::firstOrFail();
        $this->assertSame(['income', 'Penyesuaian Saldo', 'Penyesuaian saldo'], [$adj->type, $adj->category->name, $adj->description]);
        $this->assertEquals(250000, $adj->amount);

        $this->put(route('accounts.update', $bank), $form(1200000));
        $this->assertEquals(1200000, $bank->fresh()->balance);
        $this->assertEquals(50000, Transaction::where('type', 'expense')->value('amount'));

        // Saldo awal bulan tidak lagi meleset
        $this->assertEquals(1000000, $bank->fresh()->monthSummary()['start']);

        // Tanpa perubahan saldo: tidak ada transaksi baru
        $this->put(route('accounts.update', $bank), $form(1200000));
        $this->assertSame(2, Transaction::count());
    }

    public function test_transaction_sheet_form(): void
    {
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
        $res = $this->get(route('transactions.create'))->assertOk();
        // Mode panel: tanpa navigasi bawah, akun pertama terpilih, chip kategori menyertakan tipenya
        $this->assertMatchesRegularExpression('/id="acc_' . $bank->id . '" value="' . $bank->id . '"\s+checked/', $res->getContent());
        $res->assertDontSee('class="tabbar"', false)
            ->assertSee('data-type="income"', false)
            ->assertSee('data-type="expense"', false);
    }
}
