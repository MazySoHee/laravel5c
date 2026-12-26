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

class ReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($this->user);
        $this->bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
    }

    /** PNG 1x1 asli (tanpa ekstensi GD) */
    private function img(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    }

    private function form(array $extra = []): array
    {
        return $extra + [
            'account_id' => $this->bank->id, 'type' => 'expense', 'category_id' => Category::where('name', 'Makan & Minum')->value('id'),
            'amount' => 25000, 'transaction_date' => now()->toDateString(),
        ];
    }

    public function test_receipt_upload_view_replace_remove_and_delete(): void
    {
        $this->post(route('transactions.store'), $this->form(['receipt' => $this->img('struk.jpg')]))
            ->assertRedirect(route('transactions.index'));
        $tx = Transaction::firstOrFail();
        $first = $tx->receipt_path;
        $this->assertStringStartsWith("receipts/{$this->user->id}/", $first);
        Storage::disk('local')->assertExists($first);
        $this->assertEquals(-25000, $this->bank->fresh()->balance);

        $this->get(route('transactions.receipt', $tx))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('transactions.edit', $tx))->assertSee(route('transactions.receipt', $tx));

        // Ganti foto: file lama terhapus
        $this->put(route('transactions.update', $tx), $this->form(['receipt' => $this->img('baru.png')]));
        $second = $tx->fresh()->receipt_path;
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        // Edit tanpa file: foto tetap
        $this->put(route('transactions.update', $tx), $this->form(['amount' => 30000]));
        $this->assertSame($second, $tx->fresh()->receipt_path);

        // Hapus foto saja
        $this->put(route('transactions.update', $tx), $this->form(['remove_receipt' => '1']));
        $this->assertNull($tx->fresh()->receipt_path);
        Storage::disk('local')->assertMissing($second);
        $this->get(route('transactions.receipt', $tx))->assertNotFound();

        // Hapus transaksi: fotonya ikut terhapus
        $this->put(route('transactions.update', $tx), $this->form(['receipt' => $this->img('lagi.jpg')]));
        $third = $tx->fresh()->receipt_path;
        // Hapus = masih bisa diurungkan, jadi foto baru hilang setelah dihapus permanen
        $this->delete(route('transactions.destroy', $tx));
        Storage::disk('local')->assertExists($third);
        $this->travel(Transaction::UNDO_MINUTES + 1)->minutes();
        $this->artisan('model:prune', ['--model' => [Transaction::class]]);
        Storage::disk('local')->assertMissing($third);
    }

    public function test_only_owner_can_open_receipt_and_bad_files_rejected(): void
    {
        $this->post(route('transactions.store'), $this->form(['receipt' => $this->img('struk.jpg')]));
        $tx = Transaction::firstOrFail();

        foreach ([UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'), UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml'), UploadedFile::fake()->create('besar.jpg', 6000, 'image/jpeg')] as $bad) {
            $this->post(route('transactions.store'), $this->form(['receipt' => $bad]))->assertSessionHasErrors('receipt');
        }
        $this->assertSame(1, Transaction::count());

        $this->actingAs(User::factory()->create(['phone' => '089999999997']));
        $this->get(route('transactions.receipt', $tx))->assertNotFound();
    }

    public function test_deleting_account_or_user_removes_receipt_files(): void
    {
        $this->post(route('transactions.store'), $this->form(['receipt' => $this->img('a.jpg')]));
        $path = Transaction::firstOrFail()->receipt_path;
        $this->delete(route('accounts.destroy', $this->bank));
        Storage::disk('local')->assertMissing($path);

        $this->bank = Account::create(['name' => 'Bank 2', 'type' => 'bank', 'balance' => 0]);
        $this->post(route('transactions.store'), $this->form(['receipt' => $this->img('b.jpg')]));
        $path = Transaction::firstOrFail()->receipt_path;
        $this->delete(route('account.destroy'), ['delete_pin' => '123456']);
        Storage::disk('local')->assertMissing($path);
    }
}
