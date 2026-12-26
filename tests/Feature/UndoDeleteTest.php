<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UndoDeleteTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    private Transaction $trx;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 100000]);
        $this->trx = Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::where('name', 'Makan & Minum')->value('id'),
            'type' => 'expense', 'amount' => 25000, 'description' => 'Kopi', 'transaction_date' => today()->toDateString(),
            'receipt_path' => UploadedFile::fake()->create('struk.jpg', 10, 'image/jpeg')->store('receipts', 'local')]);
    }

    public function test_delete_then_undo_restores_transaction_balance_and_receipt(): void
    {
        $this->delete(route('transactions.destroy', $this->trx))->assertSessionHas('undo', route('transactions.restore', $this->trx->id));
        $this->assertSame(100000.0, (float) $this->cash->fresh()->balance);
        $this->get(route('transactions.index'))->assertDontSee('Kopi');
        Storage::disk('local')->assertExists($this->trx->receipt_path);

        $this->post(route('transactions.restore', $this->trx->id))->assertSessionHas('success', 'Transaksi dikembalikan.');
        $this->assertSame(75000.0, (float) $this->cash->fresh()->balance);
        $this->get(route('transactions.index'))->assertSee('Kopi');

        // Tidak bisa dikembalikan dua kali
        $this->post(route('transactions.restore', $this->trx->id))->assertNotFound();
        $this->assertSame(75000.0, (float) $this->cash->fresh()->balance);
    }

    public function test_undo_window_and_pruning_remove_permanently(): void
    {
        $this->delete(route('transactions.destroy', $this->trx));
        $this->travel(Transaction::UNDO_MINUTES + 1)->minutes();
        $this->withSession(['pin_last_seen' => now()->timestamp]); // anggap pengguna baru membuka kunci PIN

        $this->post(route('transactions.restore', $this->trx->id))->assertSessionHas('error', 'Waktu untuk mengurungkan sudah lewat.');
        $this->assertSame(100000.0, (float) $this->cash->fresh()->balance);

        $this->artisan('model:prune', ['--model' => [Transaction::class]])->assertSuccessful();
        $this->assertSame(0, Transaction::withTrashed()->count());
        Storage::disk('local')->assertMissing($this->trx->receipt_path);
    }

    public function test_category_with_only_recently_deleted_transactions_can_be_deleted(): void
    {
        $category = Category::create(['name' => 'Jajan', 'type' => 'expense', 'icon' => 'tag']);
        $this->trx->update(['category_id' => $category->id]);
        $this->delete(route('transactions.destroy', $this->trx));

        $this->delete(route('categories.destroy', $category))->assertSessionHas('success');
        $this->assertSame(0, Transaction::withTrashed()->count());
    }

    public function test_other_user_cannot_undo(): void
    {
        $this->delete(route('transactions.destroy', $this->trx));

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->post(route('transactions.restore', $this->trx->id))->assertNotFound();
        $this->assertTrue($this->trx->fresh()->trashed());
    }
}
