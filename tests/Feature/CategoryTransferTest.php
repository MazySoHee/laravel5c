<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTransferTest extends TestCase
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

    public function test_category_crud_and_rules(): void
    {
        foreach (['categories.index', 'categories.create', 'transfers.index', 'transfers.create'] as $page) {
            $this->get(route($page))->assertOk();
        }

        $this->post(route('categories.store'), ['name' => 'Belanja', 'type' => 'expense', 'icon' => 'shopping-cart'])
            ->assertRedirect(route('categories.index'));
        $belanja = Category::where('name', 'Belanja')->firstOrFail();
        $this->assertSame($this->user->id, $belanja->user_id);
        $this->get(route('categories.edit', $belanja))->assertOk();

        // Nama ganda pada tipe yang sama ditolak, beda tipe boleh
        $this->post(route('categories.store'), ['name' => 'Belanja', 'type' => 'expense'])->assertSessionHasErrors('name');
        $this->post(route('categories.store'), ['name' => 'Belanja', 'type' => 'income'])->assertSessionHasNoErrors();

        // Kategori yang dipakai transaksi: tidak bisa dihapus & tipe tidak bisa diubah
        $account = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 0]);
        Transaction::create([
            'account_id' => $account->id, 'category_id' => $belanja->id, 'type' => 'expense',
            'amount' => 10, 'transaction_date' => now()->toDateString(),
        ]);
        $this->delete(route('categories.destroy', $belanja))->assertSessionHas('error');
        $this->assertModelExists($belanja);
        $this->put(route('categories.update', $belanja), ['name' => 'Belanja Lain', 'type' => 'income'])
            ->assertSessionHasErrors('type');
        $this->put(route('categories.update', $belanja), ['name' => 'Belanja Bulanan', 'type' => 'expense'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Belanja Bulanan', $belanja->fresh()->name);

        // Kategori yang belum dipakai bisa dihapus
        $unused = Category::where('type', 'income')->where('name', 'Belanja')->firstOrFail();
        $this->delete(route('categories.destroy', $unused))->assertRedirect(route('categories.index'));
        $this->assertModelMissing($unused);
    }

    public function test_transfer_moves_balance_and_can_be_cancelled(): void
    {
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 100000]);
        $cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 5000]);
        $today = now()->toDateString();

        $this->post(route('transfers.store'), [
            'from_account_id' => $bank->id, 'to_account_id' => $cash->id, 'amount' => 30000, 'transfer_date' => $today,
        ])->assertRedirect(route('transfers.index'));
        $this->assertEquals(70000, $bank->fresh()->balance);
        $this->assertEquals(35000, $cash->fresh()->balance);

        // Transfer tidak dihitung sebagai pemasukan/pengeluaran
        $this->assertSame(0, Transaction::count());
        $this->get(route('transfers.index'))->assertSee('Bank → Dompet');

        // Saldo tidak cukup & akun sama ditolak, saldo tidak berubah
        $this->post(route('transfers.store'), [
            'from_account_id' => $cash->id, 'to_account_id' => $bank->id, 'amount' => 999999, 'transfer_date' => $today,
        ])->assertSessionHasErrors('amount');
        $this->post(route('transfers.store'), [
            'from_account_id' => $cash->id, 'to_account_id' => $cash->id, 'amount' => 1, 'transfer_date' => $today,
        ])->assertSessionHasErrors('to_account_id');
        $this->assertEquals(35000, $cash->fresh()->balance);
        $this->assertSame(1, Transfer::count());

        // Batalkan: saldo kembali seperti semula
        $this->delete(route('transfers.destroy', Transfer::first()))->assertRedirect(route('transfers.index'));
        $this->assertEquals(100000, $bank->fresh()->balance);
        $this->assertEquals(5000, $cash->fresh()->balance);
        $this->assertSame(0, Transfer::count());
    }

    public function test_cannot_touch_other_users_categories_or_transfers(): void
    {
        $mine = Account::create(['name' => 'Milikku', 'type' => 'cash', 'balance' => 1000]);
        $otherCategory = Category::where('name', 'Gaji')->first();

        $bob = User::factory()->create();
        $this->actingAs($bob);
        $bobAccount = Account::create(['name' => 'Bob', 'type' => 'cash', 'balance' => 1000]);

        $this->get(route('categories.edit', $otherCategory->id))->assertNotFound();
        $this->delete(route('categories.destroy', $otherCategory->id))->assertNotFound();
        // Bob tidak bisa mentransfer dari/ke akun milik user lain
        $this->post(route('transfers.store'), [
            'from_account_id' => $mine->id, 'to_account_id' => $bobAccount->id, 'amount' => 500, 'transfer_date' => now()->toDateString(),
        ])->assertSessionHasErrors('from_account_id');
        $this->post(route('transfers.store'), [
            'from_account_id' => $bobAccount->id, 'to_account_id' => $mine->id, 'amount' => 500, 'transfer_date' => now()->toDateString(),
        ])->assertSessionHasErrors('to_account_id');
        $this->assertEquals(1000, Account::withoutGlobalScopes()->find($mine->id)->balance);
    }

    public function test_old_emoji_icons_are_converted_to_svg(): void
    {
        $user = \App\Models\User::first() ?? \App\Models\User::factory()->create();
        $ids = collect(['🍔', '🦄', 'utensils', '💰', '🚗'])->map(fn ($icon) => \Illuminate\Support\Facades\DB::table('categories')->insertGetId([
            'user_id' => $user->id, 'name' => 'K' . $icon, 'type' => 'expense', 'icon' => $icon,
            'created_at' => now(), 'updated_at' => now(),
        ]));

        (require database_path('migrations/2026_12_13_300000_convert_category_emoji_to_svg_icons.php'))->up();

        $this->assertSame(['utensils', null, 'utensils', 'banknote', 'car'], $ids->map(fn ($id) => Category::withoutGlobalScopes()->find($id)->icon)->all());

        $this->post(route('categories.store'), ['name' => 'Aneh', 'type' => 'expense', 'icon' => '🦄'])->assertSessionHasErrors('icon');
        $this->get(route('categories.index'))->assertOk()->assertSee('<svg', false);
    }
}
