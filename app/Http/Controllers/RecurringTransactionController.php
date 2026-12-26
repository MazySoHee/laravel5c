<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use Illuminate\Http\Request;

class RecurringTransactionController extends Controller
{
    public function index()
    {
        return view('recurring.index', [
            'items' => RecurringTransaction::with(['account', 'category'])->orderBy('day_of_month')->get(),
        ]);
    }

    public function create()
    {
        return view('recurring.create', [
            'accounts' => Account::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get()->groupBy('type'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(TransactionController::rules($request) + [
            'day_of_month' => ['required', 'integer', 'between:1,28'],
            'installments' => ['nullable', 'integer', 'between:1,360'],
        ], [
            'day_of_month.between' => 'Pilih tanggal 1 sampai 28 agar ada di setiap bulan.',
            'installments.between' => 'Jumlah cicilan 1 sampai 360 kali.',
            'installments.integer' => 'Jumlah cicilan harus bilangan bulat.',
        ]);

        $item = RecurringTransaction::create($data + [
            'next_run_on' => RecurringTransaction::firstRunFor((int) $data['day_of_month']),
            'remaining' => $data['installments'] ?? null,
        ]);
        // Jika jatuh tempo hari ini, langsung dicatat tanpa menunggu jadwal harian
        $item->runDue();

        return redirect()->route('recurring.index')->with('success', $item->installments ? "Cicilan {$item->installments} kali disimpan." : 'Transaksi berulang disimpan.');
    }

    public function destroy(RecurringTransaction $recurring)
    {
        $recurring->delete();

        return redirect()->route('recurring.index')->with('success', 'Transaksi berulang dihentikan. Transaksi yang sudah tercatat tidak dihapus.');
    }
}
