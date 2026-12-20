<?php

namespace Tests\Feature;

use App\Http\Controllers\TransactionImportController;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TransactionImportTest extends TestCase
{
    use RefreshDatabase;

    private function upload(string $csv)
    {
        return $this->post(route('transactions.import.store'), ['file' => UploadedFile::fake()->createWithContent('data.csv', $csv)]);
    }

    public function test_import_updates_balance_and_is_all_or_nothing(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->categories()->createMany(Category::DEFAULTS);
        $wallet = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 100000]);

        $csv = "\xEF\xBB\xBFTanggal;Tipe;Akun;Kategori;Jumlah;Keterangan\n"
            ."2026-12-01;Pengeluaran;dompet;Makan & Minum;25000;Nasi goreng\n"
            ."05/12/2026;Pemasukan;Dompet;gaji;\"Rp 3.000.000\";'=HYPERLINK(\"x\")\n"
            .";;;;;\n"
            ."6/12/2026;Pengeluaran;Dompet;Transportasi;1.500,50;\n";
        $this->upload($csv)->assertRedirect(route('transactions.index'))->assertSessionHas('success', '3 transaksi berhasil diimpor.');

        $this->assertEquals(100000 - 25000 + 3000000 - 1500.5, (float) $wallet->fresh()->balance);
        $this->assertSame('=HYPERLINK("x")', Transaction::where('type', 'income')->value('description'));
        $this->assertSame('2026-12-06', Transaction::where('amount', 1500.5)->first()->transaction_date->toDateString());

        // Satu baris salah: tidak ada yang tersimpan, error menyebut nomor baris
        $bad = "Tanggal;Tipe;Akun;Kategori;Jumlah;Keterangan\n"
            ."2026-12-07;Pengeluaran;Dompet;Makan & Minum;10000;ok\n"
            ."31/02/2026;Pengeluaran;Dompet;Makan & Minum;10000;\n"
            ."2026-12-07;Pengeluaran;Bank;Makan & Minum;10000;\n"
            ."2026-12-07;Pengeluaran;Dompet;Gaji;abc;\n";
        $this->upload($bad)->assertSessionHas('importErrorCount', 3)->assertSessionHas('importErrors', [
            'Baris 3: tanggal "31/02/2026" tidak dikenali (pakai 2026-12-31 atau 31/12/2026).',
            'Baris 4: akun "Bank" tidak ditemukan.',
            'Baris 5: kategori pengeluaran "Gaji" tidak ditemukan.',
        ]);
        $this->assertSame(3, Transaction::count());

        $this->upload("tanggal,jumlah\n2026-12-01,5")->assertSessionHas('importErrorCount', 1);
        $this->post(route('transactions.import.store'), ['file' => UploadedFile::fake()->create('foto.png', 10, 'image/png')])
            ->assertSessionHasErrors('file');

        // Pengguna lain tidak bisa memakai akun "Dompet" milik orang lain
        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->upload("Tanggal;Tipe;Akun;Kategori;Jumlah;Keterangan\n2026-12-01;Pengeluaran;Dompet;Makan & Minum;1;\n")
            ->assertSessionHas('importErrorCount', 1);
        $this->assertSame(3, Transaction::withoutGlobalScopes()->count());
    }

    public function test_exported_csv_can_be_imported_back(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->categories()->createMany(Category::DEFAULTS);
        $wallet = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 0]);
        Transaction::record(['account_id' => $wallet->id, 'category_id' => Category::where('name', 'Gaji')->value('id'),
            'type' => 'income', 'amount' => 1234.5, 'transaction_date' => '2026-12-01', 'description' => '-minus di depan']);

        $csv = $this->get(route('transactions.export'))->streamedContent();
        $this->upload($csv)->assertSessionHas('success', '1 transaksi berhasil diimpor.');

        $this->assertSame(['-minus di depan'], Transaction::pluck('description')->unique()->values()->all());
        $this->assertEquals(2469, (float) $wallet->fresh()->balance);
    }

    public function test_parse_amount_formats(): void
    {
        foreach (['1500' => 1500.0, '1500,5' => 1500.5, '1.500.000' => 1500000.0, 'Rp 1.500.000,50' => 1500000.5, '1.5' => 1.5, 'abc' => null, '' => null] as $in => $out) {
            $this->assertSame($out, TransactionImportController::parseAmount((string) $in), "input: {$in}");
        }
    }
}
