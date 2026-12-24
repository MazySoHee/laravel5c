<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($this->user);
        $this->cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 100000]);
    }

    private function storeTransaction(array $extra = [])
    {
        return $this->post(route('transactions.store'), $extra + [
            'account_id' => $this->cash->id, 'type' => 'expense',
            'category_id' => Category::where('name', 'Transportasi')->value('id'),
            'amount' => 5000, 'description' => 'Parkir', 'transaction_date' => now()->subDays(3)->toDateString(),
        ]);
    }

    public function test_checkbox_saves_favorite_once(): void
    {
        $this->storeTransaction(['save_favorite' => '1'])->assertSessionHas('success', 'Transaksi berhasil ditambahkan. Disimpan juga sebagai favorit di Beranda.');
        $this->storeTransaction(['save_favorite' => '1'])->assertSessionHas('success', 'Transaksi berhasil ditambahkan. Transaksi ini sudah ada di favorit.');
        $this->storeTransaction();

        $this->assertSame(1, TransactionTemplate::count());
        $this->assertSame(3, Transaction::count());
        $this->get(route('dashboard'))->assertSee('Parkir')->assertSee(route('favorites.use', TransactionTemplate::first()));
    }

    public function test_favorite_limit(): void
    {
        foreach (range(1, TransactionTemplate::MAX) as $i) {
            $this->storeTransaction(['save_favorite' => '1', 'amount' => $i * 1000]);
        }
        $this->storeTransaction(['save_favorite' => '1', 'amount' => 99000])->assertSessionHas('success', fn ($m) => str_contains($m, 'Favorit penuh'));
        $this->assertSame(TransactionTemplate::MAX, TransactionTemplate::count());
    }

    public function test_one_tap_records_today_and_updates_balance(): void
    {
        $this->storeTransaction(['save_favorite' => '1']);
        $fav = TransactionTemplate::first();

        $this->from(route('dashboard'))->post(route('favorites.use', $fav))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', 'Tercatat: Parkir -Rp 5.000 · Dompet.');

        $tx = Transaction::latest('id')->first();
        $this->assertSame(now()->toDateString(), $tx->transaction_date->toDateString());
        $this->assertSame('Parkir', $tx->description);
        $this->assertEquals(90000, $this->cash->fresh()->balance);
    }

    public function test_delete_keeps_recorded_transactions(): void
    {
        $this->storeTransaction(['save_favorite' => '1']);
        $fav = TransactionTemplate::first();

        $this->get(route('favorites.index'))->assertOk()->assertSee('Parkir');
        $this->delete(route('favorites.destroy', $fav))->assertRedirect(route('favorites.index'));
        $this->assertSame(0, TransactionTemplate::count());
        $this->assertSame(1, Transaction::count());
        $this->get(route('favorites.index'))->assertSee('Belum ada favorit');
    }

    public function test_other_user_cannot_use_or_delete_favorite(): void
    {
        $this->storeTransaction(['save_favorite' => '1']);
        $fav = TransactionTemplate::first();

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->post(route('favorites.use', $fav))->assertNotFound();
        $this->delete(route('favorites.destroy', $fav))->assertNotFound();
        $this->get(route('favorites.index'))->assertDontSee('Parkir');
        $this->assertSame(1, TransactionTemplate::withoutGlobalScopes()->count());
        $this->assertSame(1, Transaction::withoutGlobalScopes()->count());
    }

    public function test_deleting_account_removes_its_favorites(): void
    {
        $this->storeTransaction(['save_favorite' => '1']);
        $this->cash->delete();
        $this->assertSame(0, TransactionTemplate::count());
    }
}
