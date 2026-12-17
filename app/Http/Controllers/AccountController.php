<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function index()
    {
        $accounts = Account::orderBy('id')->get();
        $holdings = \App\Models\CryptoHolding::all();
        $prices = $holdings->isEmpty() ? [] : \App\Models\CryptoHolding::prices();
        $cryptoValue = $holdings->sum(fn ($h) => $h->value($prices) ?? 0);
        $cryptoCount = $holdings->count();

        return view('accounts.index', compact('accounts', 'cryptoValue', 'cryptoCount'));
    }

    public function create()
    {
        return view('accounts.create');
    }

    public function store(Request $request)
    {
        $account = Account::create($this->validated($request));

        return redirect()->route('accounts.show', $account)->with('success', 'Akun berhasil ditambahkan.');
    }

    // Detail kartu: saldo + ringkasan bulan ini + transaksi terbaru akun
    public function show(Account $account)
    {
        return view('accounts.show', [
            'account' => $account,
            'summary' => $account->monthSummary(),
            'recent'  => $account->transactions()->with(['account', 'category'])
                ->orderByDesc('transaction_date')->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function edit(Account $account)
    {
        return view('accounts.edit', compact('account'));
    }

    public function update(Request $request, Account $account)
    {
        $data = $this->validated($request);
        $newBalance = (float) $data['balance'];
        unset($data['balance']);

        DB::transaction(function () use ($account, $data, $newBalance) {
            $account = Account::lockForUpdate()->findOrFail($account->id);
            $account->update($data);

            // Selisih saldo dicatat sebagai transaksi agar riwayat & ringkasan bulanan tetap akurat
            $diff = round($newBalance - (float) $account->balance, 2);
            if ($diff != 0) {
                $type = $diff > 0 ? 'income' : 'expense';
                Transaction::record([
                    'account_id'       => $account->id,
                    'category_id'      => Category::adjustment($type)->id,
                    'type'             => $type,
                    'amount'           => abs($diff),
                    'transaction_date' => today()->toDateString(),
                    'description'      => 'Penyesuaian saldo',
                ]);
            }
        });

        return redirect()->route('accounts.show', $account)->with('success', 'Akun berhasil diperbarui.');
    }

    public function destroy(Account $account)
    {
        $receipts = $account->transactions()->whereNotNull('receipt_path')->pluck('receipt_path')->all();
        $account->delete(); // transaksi ikut terhapus lewat cascade
        \Illuminate\Support\Facades\Storage::disk('local')->delete($receipts);

        return redirect()->route('accounts.index')->with('success', 'Akun berhasil dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'    => 'required|max:255',
            'type'    => 'required|in:cash,bank,e-wallet',
            'balance' => 'required|numeric',
            'color'   => ['nullable', Rule::in(array_keys(Account::COLORS))],
        ], [
            'name.required'   => 'Nama akun wajib diisi!',
            'type.in'         => 'Pilihan tipe tidak valid!',
            'balance.numeric' => 'Saldo harus berupa angka!',
            'color.in'        => 'Pilihan warna tidak valid!',
        ]);

        $data['color'] ??= Account::DEFAULT_COLORS[$data['type']];

        return $data;
    }
}
