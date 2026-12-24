<?php

namespace App\Http\Controllers;

use App\Models\CryptoHolding;
use App\Models\PriceAlert;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PriceAlertController extends Controller
{
    public function store(Request $request, string $coin)
    {
        abort_unless(isset(CryptoHolding::COINS[$coin]), 404);
        $data = $request->validate([
            'direction' => ['required', Rule::in(['above', 'below'])],
            'price' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
        ], [
            'direction.required' => 'Pilih naik atau turun.',
            'price.required' => 'Harga wajib diisi.',
            'price.numeric' => 'Harga harus berupa angka.',
            'price.min' => 'Harga harus lebih dari 0.',
            'price.max' => 'Harga terlalu besar.',
        ]);

        if (PriceAlert::whereNull('triggered_at')->count() >= PriceAlert::MAX) {
            return back()->withErrors(['price' => 'Maksimal '.PriceAlert::MAX.' peringatan aktif. Hapus yang tidak perlu dulu.'])->withInput();
        }

        // Harga sudah melewati target: langsung beri tahu, tidak perlu disimpan
        $current = CryptoHolding::prices()['idr'][$coin] ?? null;
        $alert = new PriceAlert($data + ['coin' => $coin]);
        if ($alert->hits($current)) {
            return back()->withErrors(['price' => 'Harga sekarang sudah Rp '.number_format($current, 0, ',', '.').'. Pilih target yang belum tercapai.'])->withInput();
        }
        $alert->save();

        return back()->with('success', 'Peringatan dibuat: '.$alert->label().'.');
    }

    public function destroy(PriceAlert $priceAlert)
    {
        $priceAlert->delete();

        return back()->with('success', 'Peringatan dihapus.');
    }
}
