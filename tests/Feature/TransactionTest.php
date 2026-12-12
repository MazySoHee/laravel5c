<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($this->user);
    }

    private function cat(string $name): int
    {
        return Category::where('name', $name)->value('id');
    }

    public function test_balance_follows_create_update_and_delete(): void
    {
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 1000]);
        $cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 0]);

        $this->post(route('transactions.store'), [
            'account_id' => $bank->id, 'type' => 'expense', 'category_id' => $this->cat('Makan & Minum'),
            'amount' => 300, 'transaction_date' => now()->toDateString(),
        ])->assertRedirect(route('transactions.index'));
        $this->assertEquals(700, $bank->fresh()->balance);

        // Ganti tipe jadi pemasukan DAN pindah akun: bank kembali utuh, dompet bertambah
        $tx = Transaction::firstOrFail();
        $this->put(route('transactions.update', $tx), [
            'account_id' => $cash->id, 'type' => 'income', 'category_id' => $this->cat('Gaji'),
            'amount' => 500, 'transaction_date' => now()->toDateString(),
        ])->assertRedirect(route('transactions.index'));
        $this->assertEquals(1000, $bank->fresh()->balance);
        $this->assertEquals(500, $cash->fresh()->balance);

        $this->delete(route('transactions.destroy', $tx))->assertRedirect(route('transactions.index'));
        $this->assertEquals(0, $cash->fresh()->balance);
        $this->assertSame(0, Transaction::count());
    }

    public function test_rejects_category_of_wrong_type_and_keeps_balance(): void
    {
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 1000]);

        $this->post(route('transactions.store'), [
            'account_id' => $bank->id, 'type' => 'expense', 'category_id' => $this->cat('Gaji'),
            'amount' => 300, 'transaction_date' => now()->toDateString(),
        ])->assertSessionHasErrors('category_id');
        $this->assertEquals(1000, $bank->fresh()->balance);
    }

    public function test_search_by_description(): void
    {
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
        foreach (['Kopi susu', 'Bensin motor'] as $desc) {
            Transaction::create([
                'account_id' => $bank->id, 'category_id' => $this->cat('Makan & Minum'), 'type' => 'expense',
                'amount' => 10, 'transaction_date' => now()->toDateString(), 'description' => $desc,
            ]);
        }

        $this->get(route('transactions.index', ['q' => 'kopi']))->assertOk()
            ->assertSee('Kopi susu')->assertDontSee('Bensin motor');
    }

    public function test_csv_export_follows_filter_and_blocks_formulas(): void
    {
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
        $tx = fn ($type, $cat, $amount, $desc) => Transaction::create([
            'account_id' => $bank->id, 'category_id' => $this->cat($cat), 'type' => $type,
            'amount' => $amount, 'transaction_date' => '2026-12-01', 'description' => $desc,
        ]);
        $tx('expense', 'Makan & Minum', 100, '=HYPERLINK("http://jahat")');
        $tx('expense', 'Makan & Minum', 1500.5, 'Kopi');
        $tx('income', 'Gaji', 5000000, 'Gaji Desember');

        $csv = $this->get(route('transactions.export', ['type' => 'expense']))->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBFTanggal;Tipe;Akun;Kategori;Jumlah;Keterangan", $csv);
        $this->assertStringContainsString(';100;', $csv);
        $this->assertStringContainsString(';1500,5;', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Gaji Desember', $csv); // filter tipe ikut berlaku

        // Data pengguna lain tidak ikut terunduh
        $this->actingAs(User::factory()->create(['phone' => '089999999998']));
        $this->assertStringNotContainsString('Kopi', $this->get(route('transactions.export'))->streamedContent());
    }

    public function test_delete_account_removes_only_own_data(): void
    {
        $makeData = function () {
            $acc = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
            Transaction::create([
                'account_id' => $acc->id, 'category_id' => $this->cat('Gaji'), 'type' => 'income',
                'amount' => 10, 'transaction_date' => now()->toDateString(),
            ]);
        };
        $makeData();

        $other = User::factory()->create(['phone' => '089999999999']);
        $this->actingAs($other);
        $other->categories()->createMany(Category::DEFAULTS);
        $makeData();
        $this->actingAs($this->user);

        $this->delete(route('account.destroy'), ['delete_pin' => '000000'])->assertSessionHasErrors('delete_pin');
        $this->assertModelExists($this->user);

        $this->delete(route('account.destroy'), ['delete_pin' => '123456'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertModelMissing($this->user);
        foreach ([Account::class, Category::class, Transaction::class] as $model) {
            $this->assertSame(0, $model::withoutGlobalScopes()->where('user_id', $this->user->id)->count());
            $this->assertGreaterThan(0, $model::withoutGlobalScopes()->where('user_id', $other->id)->count());
        }
    }

    public function test_privacy_page_is_public(): void
    {
        auth()->logout();
        $this->get(route('privacy'))->assertOk()->assertSee('Kebijakan Privasi');
        $this->get(route('register'))->assertSee(route('privacy'));
    }

    public function test_change_pin(): void
    {
        $this->from(route('profile'))->put(route('pin.update'), [
            'current_pin' => '000000', 'pin' => '654321', 'pin_confirmation' => '654321',
        ])->assertSessionHasErrors('current_pin');

        $this->from(route('profile'))->put(route('pin.update'), [
            'current_pin' => '123456', 'pin' => '654321', 'pin_confirmation' => '654321',
        ])->assertRedirect(route('profile'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('654321', $this->user->fresh()->password));
        $this->get(route('profile'))->assertOk()->assertSee('Ganti PIN');
    }
}
