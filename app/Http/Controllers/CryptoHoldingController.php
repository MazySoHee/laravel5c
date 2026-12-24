<?php

namespace App\Http\Controllers;

use App\Models\CryptoHolding;
use App\Models\PriceAlert;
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
            'wallets' => $wallets,
            'prices' => $prices,
            'chartCoins' => $chartCoins = $this->heldQuantities($holdings, $wallets)->keys(),
            'markets' => $chartCoins->isEmpty() ? [] : CryptoHolding::markets(),
            'total' => $holdings->sum(fn ($h) => $h->value($prices) ?? 0) + $wallets->sum(fn ($w) => $w->value($prices) ?? 0),
        ]);
    }

    /** Halaman detail satu koin: harga, chart, dan posisi pengguna */
    public function coin(string $coin)
    {
        abort_unless(isset(CryptoHolding::COINS[$coin]), 404);
        $market = CryptoHolding::markets()[$coin] ?? null;
        $price = $market['price'] ?? CryptoHolding::prices()['idr'][$coin] ?? null;
        PriceAlert::check(PriceAlert::where('coin', $coin)->whereNull('triggered_at')->get());
        $qty = $this->heldQuantities(CryptoHolding::where('coin', $coin)->get(), WalletAddress::all())[$coin] ?? null;

        return view('crypto.coin', [
            'coin' => $coin,
            'price' => $price,
            'qty' => $qty,
            'value' => $qty !== null && $price !== null ? (float) $qty * $price : null,
            'alerts' => PriceAlert::where('coin', $coin)->orderBy('triggered_at')->orderBy('price')->get(),
        ]);
    }

    /** Data chart satu koin (JSON); hanya koin di daftar tetap */
    public function chart(Request $request, string $coin)
    {
        abort_unless(isset(CryptoHolding::COINS[$coin]), 404);
        $request->validate(['days' => ['nullable', 'in:1,7,30,90,365'], 'type' => ['nullable', 'in:line,candle']]);

        return response()->json(['points' => CryptoHolding::chartData($coin, (int) $request->input('days', 1), $request->input('type', 'candle'))]);
    }

    /** Jumlah koin yang dipegang (catatan + wallet): [coin => jumlah], urut sesuai daftar koin */
    private function heldQuantities($holdings, $wallets)
    {
        $qty = [];
        foreach ($holdings as $h) {
            $qty[$h->coin] = bcadd($qty[$h->coin] ?? '0', (string) $h->quantity, 10);
        }
        foreach ($wallets as $w) {
            foreach ($w->balances()['coins'] ?? [] as $c => $q) {
                $qty[$c] = bcadd($qty[$c] ?? '0', (string) $q, 10);
            }
        }

        return collect(CryptoHolding::COINS)->keys()->filter(fn ($c) => isset($qty[$c]))->mapWithKeys(fn ($c) => [$c => $qty[$c]]);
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
            'coin' => ['required', Rule::in(array_keys(CryptoHolding::COINS))],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999999'],
            'cost_basis' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'note' => ['nullable', 'string', 'max:100'],
        ], [
            'coin.required' => 'Pilih koin.',
            'coin.in' => 'Koin tidak tersedia.',
            'quantity.required' => 'Jumlah koin wajib diisi.',
            'quantity.gt' => 'Jumlah koin harus lebih dari 0.',
            'cost_basis.min' => 'Modal tidak boleh negatif.',
        ]);
    }
}
