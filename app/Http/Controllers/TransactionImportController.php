<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Impor transaksi dari CSV berformat sama dengan ekspor: Tanggal;Tipe;Akun;Kategori;Jumlah;Keterangan */
class TransactionImportController extends Controller
{
    public const MAX_ROWS = 1000;

    public function create()
    {
        return view('transactions.import');
    }

    public function store(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024']], [
            'file.required' => 'Pilih file CSV.',
            'file.mimes' => 'File harus berformat CSV.',
            'file.max' => 'Ukuran file maksimal 1 MB.',
        ]);

        // Nama akun/kategori dicocokkan di PHP, bukan SQL: collation MySQL menganggap semua emoji sama
        $accounts = Account::all()->keyBy(fn ($a) => mb_strtolower(trim($a->name)));
        $categories = Category::all()->keyBy(fn ($c) => $c->type.'|'.mb_strtolower(trim($c->name)));

        [$rows, $errors] = self::parse(file_get_contents($request->file('file')->getRealPath()), $accounts, $categories);

        if ($errors) {
            return back()->with('importErrors', array_slice($errors, 0, 10))->with('importErrorCount', count($errors));
        }

        // Semua atau tidak sama sekali, supaya unggah ulang setelah perbaikan tidak membuat data ganda
        DB::transaction(fn () => array_map(fn ($row) => Transaction::record($row), $rows));

        return redirect()->route('transactions.index')->with('success', count($rows).' transaksi berhasil diimpor.');
    }

    /** @return array{0: array<int, array>, 1: array<int, string>} [baris siap simpan, pesan error per baris] */
    public static function parse(string $csv, $accounts, $categories): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        // shortcut: dipecah per baris, jadi keterangan berisi enter di dalam tanda kutip tidak didukung; form keterangan memang satu baris
        $lines = preg_split('/\r\n|\n|\r/', trim($csv));
        $delimiter = substr_count($lines[0] ?? '', ';') >= substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $header = array_map(fn ($h) => mb_strtolower(trim($h)), str_getcsv($lines[0] ?? '', $delimiter));

        if (array_slice($header, 0, 5) !== ['tanggal', 'tipe', 'akun', 'kategori', 'jumlah']) {
            return [[], ['Baris judul harus: Tanggal;Tipe;Akun;Kategori;Jumlah;Keterangan (sama dengan file ekspor).']];
        }
        if (count($lines) - 1 > self::MAX_ROWS) {
            return [[], ['Maksimal '.self::MAX_ROWS.' transaksi per file.']];
        }

        $rows = $errors = [];
        foreach (array_slice($lines, 1) as $i => $line) {
            if (trim($line, " ;,\t") === '') {
                continue;
            }
            $n = $i + 2; // nomor baris seperti di Excel (baris 1 = judul)
            [$date, $type, $account, $category, $amount, $note] = array_pad(array_map('trim', str_getcsv($line, $delimiter)), 6, '');

            $type = match (mb_strtolower($type)) {
                'pemasukan', 'income' => 'income',
                'pengeluaran', 'expense' => 'expense',
                default => null,
            };
            $parsedDate = self::parseDate($date);
            $parsedAmount = self::parseAmount($amount);
            $acc = $accounts[mb_strtolower($account)] ?? null;
            $cat = $type ? ($categories[$type.'|'.mb_strtolower($category)] ?? null) : null;

            $problem = match (true) {
                ! $parsedDate => "tanggal \"{$date}\" tidak dikenali (pakai 2026-12-31 atau 31/12/2026)",
                ! $type => 'tipe harus Pemasukan atau Pengeluaran',
                ! $acc => "akun \"{$account}\" tidak ditemukan",
                ! $cat => 'kategori '.($type === 'income' ? 'pemasukan' : 'pengeluaran')." \"{$category}\" tidak ditemukan",
                $parsedAmount === null || $parsedAmount <= 0 || $parsedAmount > 9999999999999 => "jumlah \"{$amount}\" tidak valid",
                mb_strlen($note) > 500 => 'keterangan maksimal 500 karakter',
                default => null,
            };
            if ($problem) {
                $errors[] = "Baris {$n}: {$problem}.";

                continue;
            }

            $rows[] = [
                'account_id' => $acc->id,
                'category_id' => $cat->id,
                'type' => $type,
                'amount' => $parsedAmount,
                'transaction_date' => $parsedDate,
                // Kembalikan tanda kutip pengaman formula yang ditambahkan saat ekspor
                'description' => preg_replace("/^'(?=[=+\-@\t\r])/", '', $note) ?: null,
            ];
        }

        return [$rows, $errors];
    }

    private static function parseDate(string $value): ?string
    {
        foreach (['!Y-m-d', '!j/n/Y', '!j-n-Y'] as $format) {
            $date = \DateTime::createFromFormat($format, $value);
            // getLastErrors() berisi peringatan untuk tanggal mustahil seperti 31/02 (digeser otomatis oleh PHP)
            if ($date && ! \DateTime::getLastErrors()) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** "1500", "1500,5", "1.500.000", "Rp 1.500.000,50" -> float; null bila bukan angka */
    public static function parseAmount(string $value): ?float
    {
        $value = preg_replace('/^rp\.?\s*|\s/i', '', $value);
        if (str_contains($value, ',')) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $value)) {
            $value = str_replace('.', '', $value);
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
