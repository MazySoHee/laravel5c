<?php

namespace App\Http\Controllers;

use App\Models\Passkey;
use App\Support\WebAuthn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Buka layar kunci dengan sidik jari / Face ID / Windows Hello (WebAuthn) */
class PasskeyController extends Controller
{
    public const MAX = 5;

    /** Langkah 1 pendaftaran: cek PIN, lalu kirim opsi untuk navigator.credentials.create() */
    public function options(Request $request)
    {
        $request->validate(['pin' => ['required', 'digits:6']], [
            'pin.required' => 'Masukkan PIN untuk konfirmasi.',
            'pin.digits' => 'PIN harus 6 digit angka.',
        ]);
        $user = $request->user();
        if (! Hash::check($request->input('pin'), $user->password)) {
            throw ValidationException::withMessages(['pin' => 'PIN salah.']);
        }
        if (Passkey::count() >= self::MAX) {
            WebAuthn::fail('Maksimal '.self::MAX.' perangkat. Hapus salah satu dulu.');
        }

        return response()->json([
            'challenge' => WebAuthn::challenge($request, 'register'),
            'rp' => ['name' => config('app.name'), 'id' => $request->getHost()],
            'user' => ['id' => WebAuthn::b64u(hash('sha256', 'sakuria-user-'.$user->id, true)), 'name' => $user->phone, 'displayName' => $user->name],
            'pubKeyCredParams' => array_map(fn ($alg) => ['type' => 'public-key', 'alg' => $alg], WebAuthn::ALGORITHMS),
            'excludeCredentials' => Passkey::pluck('credential_id')->map(fn ($id) => ['type' => 'public-key', 'id' => $id])->values(),
            // platform = sensor di perangkat ini (bukan kunci USB); UV wajib karena menggantikan PIN
            'authenticatorSelection' => ['authenticatorAttachment' => 'platform', 'userVerification' => 'required', 'residentKey' => 'discouraged'],
            'attestation' => 'none',
            'timeout' => 60000,
        ]);
    }

    /** Langkah 2 pendaftaran: verifikasi hasil dari perangkat lalu simpan kunci publiknya */
    public function store(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:255'],
            'clientDataJSON' => ['required', 'string', 'max:4096'],
            'authenticatorData' => ['required', 'string', 'max:4096'],
            'publicKey' => ['required', 'string', 'max:4096'],
            'publicKeyAlgorithm' => ['required', 'integer', 'in:'.implode(',', WebAuthn::ALGORITHMS)],
        ]);
        $clientData = WebAuthn::unb64u($data['clientDataJSON']);
        $authData = WebAuthn::unb64u($data['authenticatorData']);

        [$flags, $count, $rest] = WebAuthn::verify($request, 'register', 'webauthn.create', $clientData, $authData);
        $credentialId = WebAuthn::attestedCredentialId($flags, $rest);
        if (! hash_equals(WebAuthn::unb64u($data['id']), $credentialId)) {
            WebAuthn::fail('Data perangkat tidak konsisten.');
        }
        $id = WebAuthn::b64u($credentialId);
        if (Passkey::withoutGlobalScopes()->where('credential_id', $id)->exists()) {
            WebAuthn::fail('Perangkat ini sudah terdaftar.');
        }

        Passkey::create([
            'credential_id' => $id,
            'public_key' => WebAuthn::pem(WebAuthn::unb64u($data['publicKey'])),
            'sign_count' => $count,
            'name' => Passkey::deviceName($request->userAgent()),
        ]);
        $request->session()->flash('success', 'Sidik jari / Face ID aktif. Layar kunci bisa dibuka tanpa mengetik PIN.');

        return response()->json(['redirect' => route('profile')]);
    }

    public function destroy(Passkey $passkey)
    {
        $passkey->delete();

        return redirect()->route('profile')->with('success', 'Perangkat dihapus dari daftar biometrik.');
    }

    /** Layar kunci, langkah 1: challenge + daftar kunci milik pengguna ini */
    public function unlockOptions(Request $request)
    {
        $ids = Passkey::pluck('credential_id');
        if ($ids->isEmpty()) {
            WebAuthn::fail('Belum ada sidik jari / Face ID yang didaftarkan.');
        }

        return response()->json([
            'challenge' => WebAuthn::challenge($request, 'unlock'),
            'rpId' => $request->getHost(),
            'allowCredentials' => $ids->map(fn ($id) => ['type' => 'public-key', 'id' => $id])->values(),
            'userVerification' => 'required',
            'timeout' => 60000,
        ]);
    }

    /** Layar kunci, langkah 2: verifikasi tanda tangan perangkat lalu buka kunci */
    public function unlock(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:255'],
            'clientDataJSON' => ['required', 'string', 'max:4096'],
            'authenticatorData' => ['required', 'string', 'max:4096'],
            'signature' => ['required', 'string', 'max:4096'],
        ]);
        $passkey = Passkey::where('credential_id', $data['id'])->first(); // global scope: hanya milik pengguna ini
        if (! $passkey) {
            WebAuthn::fail('Perangkat ini belum didaftarkan di akunmu.');
        }

        $clientData = WebAuthn::unb64u($data['clientDataJSON']);
        $authData = WebAuthn::unb64u($data['authenticatorData']);
        [, $count] = WebAuthn::verify($request, 'unlock', 'webauthn.get', $clientData, $authData);
        if (! WebAuthn::signatureValid($passkey->public_key, $authData, $clientData, WebAuthn::unb64u($data['signature']))) {
            WebAuthn::fail('Tanda tangan perangkat tidak valid.');
        }
        // Penghitung harus naik; bila perangkat selalu mengirim 0, lewati (banyak sensor ponsel begitu)
        if (($count || $passkey->sign_count) && $count <= $passkey->sign_count) {
            WebAuthn::fail('Kunci perangkat terdeteksi disalin. Hapus lalu daftarkan ulang.');
        }
        $passkey->update(['sign_count' => $count, 'last_used_at' => now()]);

        $request->session()->forget('pin_locked');
        $request->session()->put('pin_last_seen', now()->timestamp);
        $request->session()->regenerate();

        return response()->json(['redirect' => redirect()->intended(route('dashboard'))->getTargetUrl()]);
    }
}
