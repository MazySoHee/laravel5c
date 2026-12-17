<?php

namespace App\Http\Controllers;

use App\Models\CryptoHolding;
use App\Models\WalletAddress;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CryptoHoldingController extends Controller
{
    public function index()
    {
        $holdings = CryptoHolding::orderBy('id')->get();
        $wallets = WalletAddress::orderBy('id')->get();
        $prices = $holdings->isEmpty() && $wallets->isEmpty() ? ['at' => null, 'idr' => []] : CryptoHolding::prices();

        return view('crypto.index', [
            'holdings' => $holdings,
            'wallets'  => $wallets,
            'prices'   => $prices,
            'total'    => $holdings->sum(fn ($h) => $h->value($prices) ?? 0) + $wallets->sum(fn ($w) => $w->value($prices) ?? 0),
        ]);
    }

    public function create()
    {
        return view('crypto.create');
    }

    public function store(Request $request)
    {
        CryptoHolding::create($this->validated($request));

        return redirect()->route('crypto.index')->with('success', 'Aset crypto ditambahkan.');
    }

    public function edit(CryptoHolding $crypto)
    {
        return view('crypto.edit', ['holding' => $crypto]);
    }

    public function update(Request $request, CryptoHolding $crypto)
    {
        $crypto->update($this->validated($request));

        return redirect()->route('crypto.index')->with('success', 'Aset crypto diperbarui.');
    }

    public function destroy(CryptoHolding $crypto)
    {
        $crypto->delete();

        return redirect()->route('crypto.index')->with('success', 'Aset crypto dihapus.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'coin'       => ['required', Rule::in(array_keys(CryptoHolding::COINS))],
            'quantity'   => ['required', 'numeric', 'gt:0', 'max:999999999999999'],
            'cost_basis' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'note'       => ['nullable', 'string', 'max:100'],
        ], [
            'coin.required'     => 'Pilih koin.',
            'coin.in'           => 'Koin tidak tersedia.',
            'quantity.required' => 'Jumlah koin wajib diisi.',
            'quantity.gt'       => 'Jumlah koin harus lebih dari 0.',
            'cost_basis.min'    => 'Modal tidak boleh negatif.',
        ]);
    }
}
