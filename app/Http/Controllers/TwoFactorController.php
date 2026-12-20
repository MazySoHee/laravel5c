<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Verifikasi dua langkah (2FA) dengan kode TOTP dari aplikasi authenticator, plus kode cadangan sekali pakai */
class TwoFactorController extends Controller
{
    private const MAX_FAILS = 5;

    private const CHALLENGE_SECONDS = 5 * 60;

    /** Dipanggil setelah PIN/wallet benar: pengguna belum masuk sampai kode 2FA benar */
    public static function begin(Request $request, User $user, bool $remember): RedirectResponse
    {
        $request->session()->put('two_factor_login', ['id' => $user->id, 'remember' => $remember, 'at' => now()->timestamp, 'fails' => 0]);

        return redirect()->route('two-factor.challenge');
    }

    public function showChallenge(Request $request)
    {
        if (! $this->pending($request)) {
            return redirect()->route('login');
        }

        return view('auth.two-factor');
    }

    public function challenge(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], [
            'code.required' => 'Kode wajib diisi.',
        ]);

        $pending = $this->pending($request);
        $user = $pending ? User::find($pending['id']) : null;
        if (! $user?->two_factor_confirmed_at) {
            $request->session()->forget('two_factor_login');

            return redirect()->route('login')->withErrors(['pin' => 'Waktu verifikasi habis. Silakan masuk lagi.']);
        }

        if (! $this->checkCode($user, $data['code'])) {
            // Batas per percobaan masuk: setelah 5 kali salah, PIN harus dimasukkan ulang (dan PIN punya kuncinya sendiri)
            if (++$pending['fails'] >= self::MAX_FAILS) {
                $request->session()->forget('two_factor_login');

                return redirect()->route('login')->withErrors(['pin' => 'Terlalu banyak kode salah. Silakan masuk lagi.']);
            }
            $request->session()->put('two_factor_login', $pending);

            return back()->withErrors(['code' => 'Kode salah atau sudah dipakai.']);
        }

        $request->session()->forget('two_factor_login');
        Auth::login($user, $pending['remember']);
        $request->session()->regenerate();
        $request->session()->put('pin_last_seen', now()->timestamp);

        return redirect()->intended(route('dashboard'));
    }

    /** Langkah 1: buat rahasia baru, belum aktif sampai dikonfirmasi dengan kode dari aplikasi */
    public function start(Request $request)
    {
        $request->validate(['tfa_pin' => ['required', 'current_password']], [
            'tfa_pin.required' => 'Masukkan PIN untuk mengaktifkan 2FA.',
            'tfa_pin.current_password' => 'PIN salah.',
        ]);

        $request->session()->put('two_factor_setup', Totp::secret());

        return back();
    }

    /** Langkah 2: kode dari aplikasi cocok, 2FA aktif dan kode cadangan ditampilkan sekali */
    public function confirm(Request $request)
    {
        $data = $request->validate(['tfa_code' => ['required', 'digits:6']], [
            'tfa_code.required' => 'Masukkan kode 6 digit dari aplikasi authenticator.',
            'tfa_code.digits' => 'Kode harus 6 digit angka.',
        ]);

        $secret = $request->session()->get('two_factor_setup');
        if (! $secret) {
            return back();
        }
        if (Totp::verify($secret, $data['tfa_code']) === null) {
            return back()->withErrors(['tfa_code' => 'Kode salah. Pastikan jam HP sudah otomatis, lalu coba kode terbaru.']);
        }

        $codes = self::newCodes();
        $request->user()->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
        ])->save();
        $request->session()->forget('two_factor_setup');

        return back()->with('success', '2FA aktif. Simpan kode cadangan di bawah.')->with('recovery_codes', $codes);
    }

    /** Ganti semua kode cadangan (yang lama langsung tidak berlaku) */
    public function regenerateCodes(Request $request)
    {
        $request->validate(['tfa_codes_pin' => ['required', 'current_password']], [
            'tfa_codes_pin.required' => 'Masukkan PIN untuk membuat kode cadangan baru.',
            'tfa_codes_pin.current_password' => 'PIN salah.',
        ]);
        if (! $request->user()->two_factor_confirmed_at) {
            return back();
        }

        $codes = self::newCodes();
        $request->user()->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return back()->with('success', 'Kode cadangan baru dibuat. Kode lama sudah tidak berlaku.')->with('recovery_codes', $codes);
    }

    private static function newCodes(): array
    {
        return collect(range(1, 8))->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))->all();
    }

    public function cancel(Request $request)
    {
        $request->session()->forget('two_factor_setup');

        return back();
    }

    public function destroy(Request $request)
    {
        $request->validate(['tfa_off_pin' => ['required', 'current_password']], [
            'tfa_off_pin.required' => 'Masukkan PIN untuk mematikan 2FA.',
            'tfa_off_pin.current_password' => 'PIN salah.',
        ]);

        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return back()->with('success', '2FA dimatikan.');
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get('two_factor_login');

        return $pending && now()->timestamp - $pending['at'] <= self::CHALLENGE_SECONDS ? $pending : null;
    }

    /** Kode TOTP (sekali pakai per 30 detik) atau kode cadangan (dihapus setelah dipakai) */
    private function checkCode(User $user, string $code): bool
    {
        $code = Str::lower(trim(str_replace(' ', '', $code)));

        if (preg_match('/^\d{6}$/', $code)) {
            $step = Totp::verify($user->two_factor_secret, $code);

            // Cache::add gagal bila langkah ini sudah dipakai: kode yang terlihat orang tidak bisa dipakai ulang
            return $step !== null && Cache::add("totp-used:{$user->id}:{$step}", true, 120);
        }

        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $i => $recovery) {
            if (hash_equals($recovery, $code)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }
}
