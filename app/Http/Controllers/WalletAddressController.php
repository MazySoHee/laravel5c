<?php

namespace App\Http\Controllers;

use App\Models\WalletAddress;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pantau wallet Solana lewat alamat publik (read-only). */
class WalletAddressController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'address' => [
                'required', 'string', 'max:64',
                function ($attr, $value, $fail) {
                    if (! is_string($value) || ! WalletAddress::isValidSolanaAddress(trim($value))) {
                        $fail('Alamat wallet Solana tidak valid. Salin ulang alamat publik dari aplikasi wallet-mu.');
                    }
                },
                Rule::unique('wallet_addresses')->where('user_id', $request->user()->id)->where('network', 'solana'),
            ],
            'label' => ['nullable', 'string', 'max:50'],
        ], [
            'address.required' => 'Tempel alamat wallet Solana.',
            'address.unique'   => 'Wallet ini sudah ditambahkan.',
        ]);

        WalletAddress::create(['network' => 'solana', 'address' => trim($data['address']), 'label' => $data['label'] ?? null]);

        return redirect()->route('crypto.index')->with('success', 'Wallet Solana ditambahkan. Saldonya dibaca langsung dari blockchain.');
    }

    public function destroy(WalletAddress $wallet)
    {
        $wallet->delete();

        return redirect()->route('crypto.index')->with('success', 'Wallet dihapus dari Sakuria. Isi wallet-mu tidak terpengaruh.');
    }
}
