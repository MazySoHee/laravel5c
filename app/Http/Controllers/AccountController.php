<?php

namespace App\Http\Controllers;

use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function index()
    {
        $accounts = Account::orderBy('id')->get();

        return view('accounts.index', compact('accounts'));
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
        $account->update($this->validated($request));

        return redirect()->route('accounts.show', $account)->with('success', 'Akun berhasil diperbarui.');
    }

    public function destroy(Account $account)
    {
        $account->delete();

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
