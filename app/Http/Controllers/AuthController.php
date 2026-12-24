<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\CryptoHolding;
use App\Models\Debt;
use App\Models\Passkey;
use App\Models\PaymentRequest;
use App\Models\PriceAlert;
use App\Models\RecurringTransaction;
use App\Models\SavingsGoal;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\TransactionTemplate;
use App\Models\Transfer;
use App\Models\User;
use App\Models\WalletAddress;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

class AuthController extends Controller
{
    private const LOGIN_MAX_FAILS = 5;

    private const LOGIN_LOCK_SECONDS = 15 * 60;

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'pin' => ['required', 'digits:6'],
        ], [
            'phone.required' => 'Nomor HP wajib diisi.',
            'pin.required' => 'PIN wajib diisi.',
            'pin.digits' => 'PIN harus 6 digit angka.',
        ]);

        // Kuota per nomor HP (bukan per IP): menahan tebak PIN dari banyak IP sekaligus
        $key = 'login-phone:'.trim($data['phone']);
        if (RateLimiter::tooManyAttempts($key, self::LOGIN_MAX_FAILS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            return back()->withErrors(['pin' => "Terlalu banyak PIN salah. Coba lagi dalam {$minutes} menit."])->onlyInput('phone');
        }

        // PIN disimpan (ter-hash) di kolom password, jadi Auth bawaan Laravel bisa dipakai
        if (! Auth::validate(['phone' => $data['phone'], 'password' => $data['pin']])) {
            RateLimiter::hit($key, self::LOGIN_LOCK_SECONDS);
            if (RateLimiter::attempts($key) === self::LOGIN_MAX_FAILS) {
                $this->notifyLockout($data['phone']);
            }

            return back()->withErrors(['pin' => 'Nomor HP atau PIN salah.'])->onlyInput('phone');
        }

        RateLimiter::clear($key);
        $user = Auth::getLastAttempted();
        if ($user->two_factor_confirmed_at) {
            return TwoFactorController::begin($request, $user, $request->boolean('remember'));
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function showLock(Request $request)
    {
        // Sudah tidak terkunci (mis. tombol kembali), langsung ke Beranda
        if (! $request->session()->get('pin_locked')) {
            return redirect()->route('dashboard');
        }

        return view('auth.lock');
    }

    public function unlock(Request $request)
    {
        $data = $request->validate(['pin' => ['required', 'digits:6']], [
            'pin.required' => 'PIN wajib diisi.',
            'pin.digits' => 'PIN harus 6 digit angka.',
        ]);

        // Kuota sama dengan login: layar kunci tidak boleh jadi jalan pintas menebak PIN
        $user = $request->user();
        $key = 'login-phone:'.$user->phone;
        $locked = RateLimiter::tooManyAttempts($key, self::LOGIN_MAX_FAILS);

        if (! $locked && Hash::check($data['pin'], $user->password)) {
            RateLimiter::clear($key);
            $request->session()->forget('pin_locked');
            $request->session()->put('pin_last_seen', now()->timestamp);
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        if (! $locked) {
            RateLimiter::hit($key, self::LOGIN_LOCK_SECONDS);
            if (! RateLimiter::tooManyAttempts($key, self::LOGIN_MAX_FAILS)) {
                return back()->withErrors(['pin' => 'PIN salah.']);
            }
            $this->notifyLockout($user->phone);
        }

        // Terlalu banyak salah: keluarkan sepenuhnya
        $this->logout($request);
        $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

        return redirect()->route('login')->withErrors(['pin' => "Terlalu banyak PIN salah. Coba lagi dalam {$minutes} menit."]);
    }

    /** Beri tahu pemilik akun bahwa akunnya dikunci; gagal kirim email tidak boleh menggagalkan login */
    private function notifyLockout(string $phone): void
    {
        $user = User::where('phone', trim($phone))->whereNotNull('email_verified_at')->first();
        if (! $user) {
            return;
        }

        try {
            Mail::raw(
                "Halo {$user->name},\n\nAda ".self::LOGIN_MAX_FAILS.' kali percobaan masuk dengan PIN salah ke akun Sakuria-mu, '
                .'jadi akunmu dikunci sementara selama '.(self::LOGIN_LOCK_SECONDS / 60)." menit.\n\n"
                ."Jika itu bukan kamu, segera ganti PIN di halaman Saya atau lewat Lupa PIN:\n".route('password.request'),
                fn ($m) => $m->to($user->email)->subject('Percobaan masuk mencurigakan di akun Sakuria')
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^08[0-9]{8,11}$/', 'unique:users,phone'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'pin' => ['required', 'digits:6', 'confirmed'],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'phone.required' => 'Nomor HP wajib diisi.',
            'phone.regex' => 'Nomor HP harus diawali 08 dan berisi 10–13 angka.',
            'phone.unique' => 'Nomor HP ini sudah terdaftar.',
            'email.required' => 'Email wajib diisi (dipakai jika lupa PIN).',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar.',
            'pin.required' => 'PIN wajib diisi.',
            'pin.digits' => 'PIN harus 6 digit angka.',
            'pin.confirmed' => 'Konfirmasi PIN tidak cocok.',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'email' => $data['email'],
                'password' => $data['pin'], // di-hash otomatis oleh cast 'hashed'
            ]);
            $user->categories()->createMany(Category::DEFAULTS);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $this->sendVerification($user);

        return redirect()->route('dashboard');
    }

    public function updatePin(Request $request)
    {
        $data = $request->validate([
            'current_pin' => ['required', 'current_password'],
            'pin' => ['required', 'digits:6', 'confirmed', 'different:current_pin'],
        ], [
            'current_pin.required' => 'PIN lama wajib diisi.',
            'current_pin.current_password' => 'PIN lama salah.',
            'pin.required' => 'PIN baru wajib diisi.',
            'pin.digits' => 'PIN harus 6 digit angka.',
            'pin.confirmed' => 'Konfirmasi PIN tidak cocok.',
            'pin.different' => 'PIN baru harus berbeda dari PIN lama.',
        ]);

        $request->user()->update(['password' => $data['pin']]); // di-hash otomatis oleh cast 'hashed'

        return back()->with('success', 'PIN berhasil diganti.');
    }

    public function updateEmail(Request $request)
    {
        // PIN wajib: email menentukan siapa yang bisa me-reset PIN, jadi jangan bisa diganti tanpa PIN
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$request->user()->id],
            'email_pin' => ['required', 'current_password'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai akun lain.',
            'email_pin.required' => 'Masukkan PIN untuk menyimpan email.',
            'email_pin.current_password' => 'PIN salah.',
        ]);

        $user = $request->user();
        if ($user->email === $data['email']) {
            return back()->with('success', 'Email tidak berubah.');
        }

        // Email baru wajib diverifikasi ulang sebelum bisa dipakai reset PIN
        $user->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
        $this->sendVerification($user);

        return back()->with('success', 'Email disimpan. Cek kotak masuk untuk verifikasi.');
    }

    public function verifyEmail(EmailVerificationRequest $request)
    {
        $request->fulfill();

        return redirect()->route('profile')->with('success', 'Email berhasil diverifikasi.');
    }

    public function resendVerification(Request $request)
    {
        if ($request->user()->hasVerifiedEmail() || ! $request->user()->email) {
            return back();
        }
        $this->sendVerification($request->user());

        return back()->with('success', 'Tautan verifikasi dikirim ulang. Cek juga folder spam.');
    }

    /** Gagal kirim email tidak boleh menggagalkan daftar/simpan; pengguna bisa kirim ulang dari halaman Saya */
    private function sendVerification(User $user): void
    {
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function showForgotPin()
    {
        return view('auth.forgot-pin');
    }

    public function sendPinResetLink(Request $request)
    {
        $request->validate(['email' => ['required', 'email']], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        // Hanya email terverifikasi: email salah ketik tidak boleh bisa mengambil alih akun
        if (User::where('email', $request->email)->whereNotNull('email_verified_at')->exists()) {
            Password::sendResetLink($request->only('email'));
        }

        // Pesan sama apa pun hasilnya, agar orang tidak bisa mengecek email mana yang terdaftar
        return back()->with('success', 'Jika email itu terdaftar, tautan untuk membuat PIN baru sudah dikirim. Cek juga folder spam.');
    }

    public function showResetPin(Request $request, string $token)
    {
        return view('auth.reset-pin', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function resetPin(Request $request)
    {
        $data = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'pin' => ['required', 'digits:6', 'confirmed'],
        ], [
            'pin.required' => 'PIN baru wajib diisi.',
            'pin.digits' => 'PIN harus 6 digit angka.',
            'pin.confirmed' => 'Konfirmasi PIN tidak cocok.',
        ]);

        $status = Password::reset(
            ['email' => $data['email'], 'token' => $data['token'], 'password' => $data['pin']],
            function (User $user, string $pin) {
                $user->forceFill(['password' => $pin])->setRememberToken(null); // putus sesi "ingat saya" lama
                $user->save();
                RateLimiter::clear('login-phone:'.$user->phone); // pemilik asli tidak ikut terkunci
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.'])->onlyInput('email');
        }

        return redirect()->route('login')->with('success', 'PIN baru tersimpan. Silakan masuk.');
    }

    /** Hak portabilitas data (UU PDP): seluruh data akun dalam satu file JSON */
    public function exportData(Request $request)
    {
        $user = $request->user();
        // Filter eksplisit walau ada global scope BelongsToUser: file ini berisi seluruh data pengguna
        $rows = fn (string $model) => $model::where('user_id', $user->id)->get()->map(fn ($m) => collect($m->toArray())->except(['user_id', 'receipt_path'])
            ->when($m instanceof Transaction, fn ($c) => $c->put('has_receipt', (bool) $m->receipt_path)));

        $data = [
            'exported_at' => now()->toIso8601String(),
            'profile' => $user->only(['name', 'phone', 'email', 'email_verified_at', 'solana_address', 'solana_receive', 'two_factor_confirmed_at', 'created_at']),
            'accounts' => $rows(Account::class),
            'categories' => $rows(Category::class),
            'transactions' => $rows(Transaction::class),
            'transfers' => $rows(Transfer::class),
            'recurring_transactions' => $rows(RecurringTransaction::class),
            'savings_goals' => $rows(SavingsGoal::class),
            'debts' => $rows(Debt::class),
            'subscriptions' => $rows(Subscription::class),
            'crypto_holdings' => $rows(CryptoHolding::class),
            'wallet_addresses' => $rows(WalletAddress::class),
            'payment_requests' => $rows(PaymentRequest::class),
            'favorite_transactions' => $rows(TransactionTemplate::class),
            'biometric_devices' => $rows(Passkey::class),
            'price_alerts' => $rows(PriceAlert::class),
        ];

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'sakuria-data-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    public function destroyAccount(Request $request)
    {
        $request->validate(
            ['delete_pin' => ['required', 'current_password']],
            ['delete_pin.required' => 'Masukkan PIN untuk menghapus akun.', 'delete_pin.current_password' => 'PIN salah.'],
        );

        $user = $request->user();
        // Logout dulu: logout menyimpan remember_token, yang akan membuat ulang user bila sudah terhapus
        Auth::logout();

        DB::transaction(function () use ($user) {
            // Transaksi, transaksi berulang, dan langganan dihapus dulu: kategori dilindungi restrictOnDelete, jadi cascade dari user bisa gagal
            Transaction::where('user_id', $user->id)->delete();
            RecurringTransaction::where('user_id', $user->id)->delete();
            Subscription::where('user_id', $user->id)->delete();
            $user->delete(); // akun, kategori, transfer ikut terhapus lewat cascadeOnDelete
        });
        Storage::disk('local')->deleteDirectory('receipts/'.$user->id);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Akun dan seluruh datamu sudah dihapus.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
