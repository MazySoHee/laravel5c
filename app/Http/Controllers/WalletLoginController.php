<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WalletAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Masuk dengan wallet Solana (gaya Sign-In with Solana): server membuat pesan sekali pakai,
 * wallet menandatanganinya, server memverifikasi tanda tangan ed25519. Tidak ada kunci yang dikirim/disimpan.
 */
class WalletLoginController extends Controller
{
    private const PURPOSES = ['login' => 'Masuk ke Sakuria', 'link' => 'Tautkan wallet ke akun Sakuria'];

    private const TTL_SECONDS = 300;

    /** Buat pesan untuk ditandatangani; disimpan di sesi agar server memverifikasi pesannya sendiri, bukan kiriman browser */
    public function challenge(Request $request)
    {
        $data = $request->validate([
            'address' => ['required', 'string', 'max:64'],
            'purpose' => ['required', 'in:login,link'],
        ]);
        if (! WalletAddress::isValidSolanaAddress($data['address'])) {
            throw ValidationException::withMessages(['address' => 'Alamat wallet Solana tidak valid.']);
        }
        if ($data['purpose'] === 'link' && ! $request->user()) {
            abort(401);
        }

        $now = now();
        // Domain & tujuan ikut ditandatangani: tanda tangan untuk situs/tujuan lain tidak bisa dipakai di sini
        $message = implode("\n", [
            $request->getHost().' meminta tanda tangan wallet Solana-mu.',
            '',
            'Tujuan: '.self::PURPOSES[$data['purpose']],
            'Alamat: '.$data['address'],
            'Nonce: '.Str::random(24),
            'Dibuat: '.$now->toIso8601String(),
            'Berlaku sampai: '.$now->copy()->addSeconds(self::TTL_SECONDS)->toIso8601String(),
            '',
            'Ini hanya tanda tangan, bukan transaksi. Tidak ada biaya dan tidak ada dana yang berpindah.',
        ]);

        $request->session()->put('wallet_challenge', [
            'address' => $data['address'],
            'purpose' => $data['purpose'],
            'message' => $message,
            'expires' => $now->timestamp + self::TTL_SECONDS,
        ]);

        return response()->json(['message' => $message]);
    }

    public function login(Request $request)
    {
        $address = $this->verify($request, 'login');

        $user = User::where('solana_address', $address)->first();
        if (! $user) {
            throw ValidationException::withMessages(['wallet' => 'Wallet ini belum ditautkan ke akun Sakuria. Masuk dengan nomor HP dulu, lalu tautkan di menu Saya.']);
        }

        // Wallet menggantikan PIN, bukan kode 2FA
        if ($user->two_factor_confirmed_at) {
            return response()->json(['redirect' => TwoFactorController::begin($request, $user, false)->getTargetUrl()]);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('pin_last_seen', now()->timestamp);

        return response()->json(['redirect' => redirect()->intended(route('dashboard'))->getTargetUrl()]);
    }

    public function link(Request $request)
    {
        $request->validate(['pin' => ['required', 'digits:6']], [
            'pin.required' => 'Masukkan PIN untuk konfirmasi.',
            'pin.digits' => 'PIN harus 6 digit angka.',
        ]);
        $user = $request->user();
        if (! Hash::check($request->input('pin'), $user->password)) {
            throw ValidationException::withMessages(['pin' => 'PIN salah.']);
        }

        $address = $this->verify($request, 'link');
        if (User::where('solana_address', $address)->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['wallet' => 'Wallet ini sudah ditautkan ke akun Sakuria lain.']);
        }

        $user->forceFill(['solana_address' => $address])->save();
        session()->flash('success', 'Wallet ditautkan. Sekarang kamu bisa masuk dengan wallet ini.');

        return response()->json(['redirect' => route('profile')]);
    }

    public function unlink(Request $request)
    {
        $request->user()->forceFill(['solana_address' => null, 'solana_receive' => false])->save();

        return redirect()->route('profile')->with('success', 'Wallet dilepas. Masuk dengan wallet tidak bisa dipakai lagi.');
    }

    /** Cocokkan tanda tangan dengan pesan di sesi (sekali pakai); kembalikan alamat wallet yang terbukti */
    private function verify(Request $request, string $purpose): string
    {
        $data = $request->validate([
            'address' => ['required', 'string', 'max:64'],
            'signature' => ['required', 'string', 'max:200'],
        ]);
        $challenge = $request->session()->pull('wallet_challenge'); // pull: tidak bisa dipakai dua kali
        $fail = fn () => throw ValidationException::withMessages(['wallet' => 'Tanda tangan tidak valid atau sudah kedaluwarsa. Coba lagi.']);

        if (! $challenge || $challenge['purpose'] !== $purpose || $challenge['address'] !== $data['address'] || $challenge['expires'] < now()->timestamp) {
            $fail();
        }

        $publicKey = WalletAddress::solanaPublicKey($data['address']);
        $signature = base64_decode($data['signature'], true);
        if ($publicKey === null || $signature === false || strlen($signature) !== 64 /* tanda tangan ed25519 */
            || ! sodium_crypto_sign_verify_detached($signature, $challenge['message'], $publicKey)) {
            $fail();
        }

        return $data['address'];
    }
}
