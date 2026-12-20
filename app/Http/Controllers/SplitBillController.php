<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\Debt;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Patungan: catat pengeluaran penuh yang saya bayar, lalu buat piutang bagi rata untuk tiap teman */
class SplitBillController extends Controller
{
    public function create()
    {
        return view('split-bills.create', [
            'accounts' => Account::orderBy('name')->get(),
            'categories' => Category::where('type', 'expense')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['type' => 'expense']);
        $data = $request->validate(array_merge(TransactionController::rules($request), [
            'description' => ['required', 'string', 'max:500'],
            'transaction_date' => ['required', 'date'],
            'people' => ['required', 'string', 'max:2000'],
            'include_me' => ['boolean'],
        ]), [
            'amount.required' => 'Isi total tagihan.',
            'description.required' => 'Isi keterangan patungan.',
            'people.required' => 'Isi nama teman yang ikut patungan.',
            'category_id.exists' => 'Pilih kategori pengeluaran.',
        ]);

        $people = self::parsePeople($data['people']);
        $total = (int) round($data['amount']);
        $heads = count($people) + ($request->boolean('include_me', true) ? 1 : 0);
        $share = intdiv($total, $heads); // sisa pembagian (paling banyak beberapa rupiah) ditanggung pembayar

        if ($share < 1) {
            throw ValidationException::withMessages(['amount' => 'Total terlalu kecil untuk dibagi ke semua orang.']);
        }

        $description = $data['description'];
        DB::transaction(function () use ($data, $total, $people, $share, $description) {
            Transaction::record([
                'account_id' => $data['account_id'],
                'category_id' => $data['category_id'],
                'type' => 'expense',
                'amount' => $total,
                'description' => $description.' (patungan '.count($people).' teman)',
                'transaction_date' => $data['transaction_date'],
            ]);
            foreach ($people as $person) {
                Debt::create(['type' => 'receivable', 'person' => $person, 'amount' => $share, 'note' => 'Patungan: '.$description]);
            }
        });

        return redirect()->route('debts.index')
            ->with('success', 'Patungan dicatat: '.count($people).' teman masing-masing Rp '.number_format($share, 0, ',', '.').'.');
    }

    /** Nama dipisah koma atau baris baru; duplikat (tanpa beda huruf besar/kecil) dibuang */
    public static function parsePeople(string $raw): array
    {
        $people = collect(preg_split('/[,\n]+/', $raw))->map(fn ($n) => trim($n))->filter()
            ->unique(fn ($n) => mb_strtolower($n))->values()->all();

        if ($people === [] || count($people) > 20) {
            throw ValidationException::withMessages(['people' => 'Isi 1 sampai 20 nama teman.']);
        }
        foreach ($people as $name) {
            if (mb_strlen($name) > 100) {
                throw ValidationException::withMessages(['people' => 'Nama teman maksimal 100 karakter.']);
            }
        }

        return $people;
    }
}
