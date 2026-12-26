<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CryptoHoldingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DebtController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\NetWorthController;
use App\Http\Controllers\PasskeyController;
use App\Http\Controllers\PaymentRequestController;
use App\Http\Controllers\PriceAlertController;
use App\Http\Controllers\RecurringTransactionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SavingsGoalController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SolanaSendController;
use App\Http\Controllers\SplitBillController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransactionImportController;
use App\Http\Controllers\TransactionTemplateController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserTransferController;
use App\Http\Controllers\WalletAddressController;
use App\Http\Controllers\WalletLoginController;
use App\Http\Controllers\YearRecapController;
use App\Http\Middleware\PinLock;
use Illuminate\Support\Facades\Route;

Route::view('/privasi', 'privacy')->name('privacy');
Route::view('/syarat', 'terms')->name('terms');
// Tamu melihat halaman depan, pengguna yang sudah masuk langsung ke Beranda
Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : view('welcome'))->name('home');

// Prefix ketiga di throttle memisahkan kuota per aksi (tanpa itu semua route berbagi satu kuota per IP/user)

// Halaman untuk tamu (belum login)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    // Maks. 5 percobaan PIN per menit, mencegah tebak-tebakan PIN
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1,login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1,register');
    Route::get('/lupa-pin', [AuthController::class, 'showForgotPin'])->name('password.request');
    Route::post('/lupa-pin', [AuthController::class, 'sendPinResetLink'])->name('password.email')->middleware('throttle:3,1,password.email');
    // Nama route 'password.reset' dipakai oleh email reset bawaan Laravel
    Route::get('/reset-pin/{token}', [AuthController::class, 'showResetPin'])->name('password.reset');
    Route::post('/reset-pin', [AuthController::class, 'resetPin'])->name('password.update')->middleware('throttle:5,1,password.update');
    // Langkah kedua setelah PIN/wallet benar, bila 2FA aktif
    Route::get('/login/2fa', [TwoFactorController::class, 'showChallenge'])->name('two-factor.challenge');
    Route::post('/login/2fa', [TwoFactorController::class, 'challenge'])->middleware('throttle:5,1,two-factor.challenge');
});

// Pesan untuk ditandatangani wallet: dipakai saat masuk (tamu) maupun menautkan (sudah login)
Route::post('/wallet/tantangan', [WalletLoginController::class, 'challenge'])->name('wallet.challenge')->middleware('throttle:20,1,wallet.challenge');
Route::post('/login/wallet', [WalletLoginController::class, 'login'])->name('wallet.login')->middleware(['guest', 'throttle:10,1,wallet.login']);

// Layar kunci PIN dan keluar: wajib login, tapi tidak ikut terkunci
Route::middleware('auth')->group(function () {
    Route::get('/kunci', [AuthController::class, 'showLock'])->name('lock');
    Route::post('/kunci', [AuthController::class, 'unlock'])->name('lock.unlock')->middleware('throttle:5,1,unlock');
    Route::post('/kunci/biometrik/opsi', [PasskeyController::class, 'unlockOptions'])->name('lock.biometric.options')->middleware('throttle:10,1,lock.biometric');
    Route::post('/kunci/biometrik', [PasskeyController::class, 'unlock'])->name('lock.biometric')->middleware('throttle:10,1,lock.biometric');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

// Halaman yang wajib login
Route::middleware(['auth', PinLock::class])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::resource('accounts', AccountController::class);
    Route::get('/transactions/{transaction}/struk', [TransactionController::class, 'receipt'])->name('transactions.receipt');
    Route::get('/transactions/crypto', [TransactionController::class, 'crypto'])->name('transactions.crypto');
    Route::get('/transactions/ekspor', [TransactionController::class, 'export'])->name('transactions.export');
    Route::get('/transactions/impor', [TransactionImportController::class, 'create'])->name('transactions.import');
    Route::post('/transactions/impor', [TransactionImportController::class, 'store'])->name('transactions.import.store')->middleware('throttle:10,1,transactions.import');
    Route::post('/saya/biometrik/opsi', [PasskeyController::class, 'options'])->name('passkeys.options')->middleware('throttle:5,1,passkeys.options');
    Route::post('/saya/biometrik', [PasskeyController::class, 'store'])->name('passkeys.store')->middleware('throttle:5,1,passkeys.store');
    Route::delete('/saya/biometrik/{passkey}', [PasskeyController::class, 'destroy'])->name('passkeys.destroy');
    Route::get('/cari', [SearchController::class, 'index'])->name('search');
    Route::get('/kekayaan', [NetWorthController::class, 'index'])->name('networth.index');
    Route::get('/kalender', [CalendarController::class, 'index'])->name('calendar.index');
    Route::get('/kalender/jadwal.ics', [CalendarController::class, 'export'])->name('calendar.export')->middleware('throttle:10,1,calendar.export');
    Route::get('/favorit', [TransactionTemplateController::class, 'index'])->name('favorites.index');
    Route::post('/favorit/{favorite}/pakai', [TransactionTemplateController::class, 'use'])->name('favorites.use')->middleware('throttle:30,1,favorites.use');
    Route::delete('/favorit/{favorite}', [TransactionTemplateController::class, 'destroy'])->name('favorites.destroy');
    Route::post('/transactions/{id}/urungkan', [TransactionController::class, 'restore'])->name('transactions.restore')->whereNumber('id')->middleware('throttle:30,1,transactions.restore');
    Route::get('/transactions/tebak', [TransactionController::class, 'guess'])->name('transactions.guess')->middleware('throttle:60,1,transactions.guess');
    Route::post('/transactions/kilat', [TransactionController::class, 'quick'])->name('transactions.quick')->middleware('throttle:30,1,transactions.quick');
    Route::resource('transactions', TransactionController::class)->except('show');
    Route::resource('categories', CategoryController::class)->except('show');
    Route::resource('goals', SavingsGoalController::class)->except('show');
    Route::get('/crypto/koin/{coin}', [CryptoHoldingController::class, 'coin'])->name('crypto.coin');
    Route::get('/crypto/harga/{coin}', [CryptoHoldingController::class, 'chart'])->name('crypto.chart')->middleware('throttle:60,1');
    Route::post('/crypto/koin/{coin}/peringatan', [PriceAlertController::class, 'store'])->name('price-alerts.store')->middleware('throttle:20,1,price-alerts.store');
    Route::delete('/crypto/peringatan/{priceAlert}', [PriceAlertController::class, 'destroy'])->name('price-alerts.destroy');
    Route::resource('crypto', CryptoHoldingController::class)->except('show')->parameters(['crypto' => 'crypto']);
    Route::post('/crypto/wallet', [WalletAddressController::class, 'store'])->name('wallets.store')->middleware('throttle:10,1,wallets.store');
    Route::delete('/crypto/wallet/{wallet}', [WalletAddressController::class, 'destroy'])->name('wallets.destroy');
    Route::resource('subscriptions', SubscriptionController::class)->except('show');
    Route::post('/goals/{goal}/setor', [SavingsGoalController::class, 'deposit'])->name('goals.deposit');
    Route::resource('utang', DebtController::class)->except('show')->names('debts')->parameters(['utang' => 'debt']);
    Route::post('/utang/{debt}/lunas', [DebtController::class, 'togglePaid'])->name('debts.paid');
    Route::get('/patungan', [SplitBillController::class, 'create'])->name('split-bills.create');
    Route::post('/patungan', [SplitBillController::class, 'store'])->name('split-bills.store');
    Route::resource('recurring', RecurringTransactionController::class)->only(['index', 'create', 'store', 'destroy']);
    Route::resource('transfers', TransferController::class)->only(['index', 'create', 'store', 'destroy']);
    Route::get('/kirim', [UserTransferController::class, 'index'])->name('user-transfers.index');
    Route::get('/kirim/baru', [UserTransferController::class, 'create'])->name('user-transfers.create');
    // Dibatasi: cek nomor HP membuka nama (disamarkan) pemiliknya
    Route::get('/kirim/penerima', [UserTransferController::class, 'lookup'])->name('user-transfers.lookup')->middleware('throttle:20,1,user-transfers.lookup');
    // Kirim SOL sungguhan dari wallet pengguna (diverifikasi di blockchain sebelum dicatat)
    Route::get('/kirim/sol', [SolanaSendController::class, 'create'])->name('solana-send.create');
    Route::post('/kirim/sol/siapkan', [SolanaSendController::class, 'prepare'])->name('solana-send.prepare')->middleware('throttle:10,1,solana-send.prepare');
    Route::post('/kirim/sol/konfirmasi', [SolanaSendController::class, 'confirm'])->name('solana-send.confirm')->middleware('throttle:60,1,solana-send.confirm');
    // Minta bayar lewat QR Solana Pay
    Route::get('/minta-bayar', [PaymentRequestController::class, 'index'])->name('payment-requests.index');
    Route::post('/minta-bayar', [PaymentRequestController::class, 'store'])->name('payment-requests.store')->middleware('throttle:10,1,payment-requests.store');
    Route::get('/minta-bayar/{paymentRequest}', [PaymentRequestController::class, 'show'])->name('payment-requests.show');
    Route::get('/minta-bayar/{paymentRequest}/status', [PaymentRequestController::class, 'status'])->name('payment-requests.status')->middleware('throttle:40,1,payment-requests.status');
    Route::delete('/minta-bayar/{paymentRequest}', [PaymentRequestController::class, 'destroy'])->name('payment-requests.destroy');
    Route::post('/kirim', [UserTransferController::class, 'store'])->name('user-transfers.store')->middleware('throttle:5,1,user-transfers.store');
    Route::get('/anggaran', [BudgetController::class, 'index'])->name('budgets.index');
    Route::post('/anggaran/50-30-20', [BudgetController::class, 'apply'])->name('budgets.apply')->middleware('throttle:10,1,budgets.apply');
    Route::get('/acara', [EventController::class, 'index'])->name('events.index');
    Route::get('/acara/{tag}', [EventController::class, 'show'])->name('events.show')->where('tag', '[\pL\pN_]{2,40}');
    Route::get('/rekap/{year?}', [YearRecapController::class, 'show'])->name('recap.show')->whereNumber('year');
    Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
    Route::view('/saya', 'profile')->name('profile');
    Route::view('/panduan', 'guide')->name('guide');
    Route::get('/email/verifikasi/{id}/{hash}', [AuthController::class, 'verifyEmail'])->middleware('signed')->name('verification.verify');
    Route::post('/email/kirim-ulang', [AuthController::class, 'resendVerification'])->middleware('throttle:3,1,verification.send')->name('verification.send');
    Route::put('/saya/email', [AuthController::class, 'updateEmail'])->name('email.update')->middleware('throttle:5,1,email.update');
    Route::post('/saya/wallet', [WalletLoginController::class, 'link'])->name('wallet.link')->middleware('throttle:5,1,wallet.link');
    Route::delete('/saya/wallet', [WalletLoginController::class, 'unlink'])->name('wallet.unlink');
    Route::put('/saya/wallet/terima', [SolanaSendController::class, 'toggleReceive'])->name('wallet.receive');
    Route::post('/saya/2fa', [TwoFactorController::class, 'start'])->name('two-factor.start')->middleware('throttle:5,1,two-factor.start');
    Route::post('/saya/2fa/konfirmasi', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm')->middleware('throttle:5,1,two-factor.confirm');
    Route::post('/saya/2fa/batal', [TwoFactorController::class, 'cancel'])->name('two-factor.cancel');
    Route::post('/saya/2fa/kode-cadangan', [TwoFactorController::class, 'regenerateCodes'])->name('two-factor.codes')->middleware('throttle:5,1,two-factor.codes');
    Route::get('/saya/perangkat', [DeviceController::class, 'index'])->name('devices.index');
    Route::delete('/saya/perangkat', [DeviceController::class, 'destroyOthers'])->name('devices.destroy-others')->middleware('throttle:5,1,devices.destroy-others');
    Route::delete('/saya/2fa', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy')->middleware('throttle:5,1,two-factor.destroy');
    Route::put('/saya/pin', [AuthController::class, 'updatePin'])->name('pin.update')->middleware('throttle:5,1,pin.update');
    Route::get('/saya/ekspor-data', [AuthController::class, 'exportData'])->name('account.export')->middleware('throttle:3,1,account.export');
    Route::delete('/saya', [AuthController::class, 'destroyAccount'])->name('account.destroy')->middleware('throttle:5,1,account.destroy');
});
