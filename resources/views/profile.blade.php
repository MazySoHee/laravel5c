@extends('layouts.app')

@section('title', 'Saya')

@section('content')
@php $user = auth()->user(); @endphp

<section class="panel profile">
    <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
    <div class="list-body">
        <div class="list-title">{{ $user->name }}</div>
        <div class="list-sub">{{ $user->phone }}</div>
    </div>
</section>

@php
    $emailState = ! $user->email ? 'Belum diisi' : ($user->hasVerifiedEmail() ? 'Terverifikasi' : 'Belum diverifikasi');
    $openEmail = $errors->hasAny(['email', 'email_pin']);
    $openPin = $errors->hasAny(['current_pin', 'pin', 'pin_confirmation']);
@endphp

<div class="section-head"><h2 class="section-title">Keamanan</h2></div>
<div class="panel list">
<details class="menu-details" @if ($openEmail || ! $user->email) open @endif>
    <summary class="list-item">
        <span class="cat-icon" aria-hidden="true"><x-icon name="mail" /></span>
        <span class="list-body"><span class="list-title">Email untuk lupa PIN</span><span class="list-sub">{{ $user->email ? $user->email.' · '.$emailState : $emailState }}</span></span>
        <x-icon name="chevron-right" size="18" class="menu-chevron" />
    </summary>
    <div class="menu-body">

<form action="{{ route('email.update') }}" method="POST">
    @csrf
    @method('PUT')
    @if (! $user->email)
        <p class="hint menu-note">Kamu belum punya email. Tanpa email, PIN yang terlupa tidak bisa dipulihkan.</p>
    @elseif (! $user->hasVerifiedEmail())
        <p class="hint menu-note">Belum diverifikasi. Buka tautan di email agar email ini bisa dipakai saat lupa PIN.</p>
    @endif
    <div class="field">
        <label class="label" for="email">Email</label>
        <input class="input @error('email') is-invalid @enderror" type="email" name="email" id="email"
               autocomplete="email" placeholder="nama@email.com" required
               value="{{ old('email', $user->email) }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email') <div class="error-text" id="email-error">{{ $message }}</div> @enderror
    </div>
    <div class="field">
        <label class="label" for="email_pin">PIN saat ini</label>
        <input class="input input-pin @error('email_pin') is-invalid @enderror" type="password" name="email_pin" id="email_pin"
               inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••" autocomplete="current-password"
               @error('email_pin') aria-invalid="true" aria-describedby="email_pin-error" @enderror>
        @error('email_pin') <div class="error-text" id="email_pin-error">{{ $message }}</div> @enderror
    </div>
    <button type="submit" class="btn btn-block">Simpan Email</button>
</form>

@if ($user->email && ! $user->hasVerifiedEmail())
    <form action="{{ route('verification.send') }}" method="POST" style="margin-top: 10px">
        @csrf
        <button type="submit" class="btn btn-ghost btn-block">Kirim ulang email verifikasi</button>
    </form>
@endif
    </div>
</details>

<details class="menu-details" @if ($openPin) open @endif>
    <summary class="list-item">
        <span class="cat-icon" aria-hidden="true"><x-icon name="lock" /></span>
        <span class="list-body"><span class="list-title">Ganti PIN</span><span class="list-sub">PIN 6 digit untuk masuk dan konfirmasi</span></span>
        <x-icon name="chevron-right" size="18" class="menu-chevron" />
    </summary>
    <div class="menu-body">
<form action="{{ route('pin.update') }}" method="POST">
    @csrf
    @method('PUT')
    @foreach (['current_pin' => 'PIN lama', 'pin' => 'PIN baru', 'pin_confirmation' => 'Ulangi PIN baru'] as $field => $label)
        <div class="field">
            <label class="label" for="{{ $field }}">{{ $label }}</label>
            <input class="input input-pin @error($field) is-invalid @enderror" type="password" name="{{ $field }}" id="{{ $field }}"
                   inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••"
                   autocomplete="{{ $field === 'current_pin' ? 'current-password' : 'new-password' }}"
                   @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
            @error($field) <div class="error-text" id="{{ $field }}-error">{{ $message }}</div> @enderror
        </div>
    @endforeach
    <button type="submit" class="btn btn-block">Simpan PIN</button>
</form>
    </div>
</details>

@php $passkeys = \App\Models\Passkey::orderBy('id')->get(); @endphp
<details class="menu-details" id="biometric">
    <summary class="list-item">
        <span class="cat-icon" aria-hidden="true"><x-icon name="fingerprint" /></span>
        <span class="list-body"><span class="list-title">Sidik jari / Face ID</span>
            <span class="list-sub">{{ $passkeys->isEmpty() ? 'Belum aktif' : 'Aktif di '.$passkeys->count().' perangkat' }}</span></span>
        <x-icon name="chevron-right" size="18" class="menu-chevron" />
    </summary>
    <div class="menu-body">
        <p class="hint menu-note">Buka layar kunci dengan sensor sidik jari, wajah, atau Windows Hello di perangkat ini. Data biometrik tidak pernah dikirim ke Sakuria; perangkatmu hanya menandatangani tantangan sekali pakai.</p>
        @if ($passkeys->isNotEmpty())
            <ul class="list passkey-list" aria-label="Perangkat biometrik terdaftar">
                @foreach ($passkeys as $key)
                    <li class="list-item">
                        <span class="list-body">
                            <span class="list-title">{{ $key->name }}</span>
                            <span class="list-sub">{{ $key->last_used_at ? 'Terakhir dipakai '.$key->last_used_at->diffForHumans() : 'Didaftarkan '.$key->created_at->translatedFormat('j M Y') }}</span>
                        </span>
                        <form action="{{ route('passkeys.destroy', $key) }}" method="POST" onsubmit="return confirm('Hapus {{ $key->name }}? Layar kunci di perangkat itu kembali memakai PIN.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="icon-btn is-danger" aria-label="Hapus {{ $key->name }}"><x-icon name="trash" size="18" /></button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        <div id="biometric-form">
            <div class="field">
                <label class="label" for="biometric_pin">PIN saat ini</label>
                <input class="input input-pin" type="password" id="biometric_pin" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                       placeholder="••••••" autocomplete="current-password" aria-describedby="biometric-error">
            </div>
            <div class="error-text" id="biometric-error" role="alert"></div>
            <button type="button" class="btn btn-ghost btn-block" id="biometric-add"><x-icon name="fingerprint" size="18" /> Aktifkan di perangkat ini</button>
        </div>
        <p class="hint" id="biometric-unsupported" hidden>Browser ini belum mendukung biometrik, atau Sakuria dibuka lewat alamat yang tidak aman (bukan HTTPS/localhost).</p>
    </div>
</details>
@include('partials.webauthn')
<script>
    (function () {
        var btn = document.getElementById('biometric-add'), err = document.getElementById('biometric-error'), pin = document.getElementById('biometric_pin');
        if (!sakuriaBiometric.supported()) {
            document.getElementById('biometric-form').hidden = true;
            document.getElementById('biometric-unsupported').hidden = false;
            return;
        }
        btn.addEventListener('click', async function () {
            err.textContent = '';
            if (!/^[0-9]{6}$/.test(pin.value)) { err.textContent = 'Masukkan PIN 6 digit untuk konfirmasi.'; pin.focus(); return; }
            btn.disabled = true;
            try {
                location.href = (await sakuriaBiometric.register('{{ route('passkeys.options') }}', '{{ route('passkeys.store') }}', pin.value)).redirect;
            } catch (e) {
                err.textContent = e.message;
                btn.disabled = false;
            }
        });
    })();
</script>

@php
    $tfaSetup = session('two_factor_setup');
    $openTfa = $tfaSetup || session('recovery_codes') || $errors->hasAny(['tfa_pin', 'tfa_code', 'tfa_off_pin', 'tfa_codes_pin']);
@endphp
<details class="menu-details" id="2fa" @if ($openTfa) open @endif>
    <summary class="list-item">
        <span class="cat-icon" aria-hidden="true"><x-icon name="shield" /></span>
        <span class="list-body"><span class="list-title">Verifikasi Dua Langkah (2FA)</span>
            <span class="list-sub">{{ $user->two_factor_confirmed_at ? 'Aktif sejak '.$user->two_factor_confirmed_at->translatedFormat('j M Y') : 'Mati' }}</span></span>
        <x-icon name="chevron-right" size="18" class="menu-chevron" />
    </summary>
    <div class="menu-body">
    @if (session('recovery_codes'))
        <p class="hint menu-note"><strong>Kode cadangan</strong>, hanya ditampilkan sekali. Catat atau screenshot, lalu simpan di tempat aman. Pakai salah satunya kalau HP hilang; tiap kode hanya berlaku sekali.</p>
        <ul class="hint" style="font-family: monospace; columns: 2; margin: 8px 0 12px">
            @foreach (session('recovery_codes') as $code) <li>{{ $code }}</li> @endforeach
        </ul>
    @endif

    @if ($user->two_factor_confirmed_at)
        <p class="hint menu-note">Setiap masuk (dengan PIN maupun wallet), Sakuria meminta kode dari aplikasi authenticator. Sisa kode cadangan: {{ count($user->two_factor_recovery_codes ?? []) }}.</p>
        <form action="{{ route('two-factor.codes') }}" method="POST" style="margin-bottom: 16px"
              onsubmit="return confirm('Buat kode cadangan baru? Kode lama langsung tidak berlaku.')">
            @csrf
            <div class="field">
                <label class="label" for="tfa_codes_pin">PIN saat ini</label>
                <input class="input input-pin @error('tfa_codes_pin') is-invalid @enderror" type="password" name="tfa_codes_pin" id="tfa_codes_pin"
                       inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••" autocomplete="current-password"
                       @error('tfa_codes_pin') aria-invalid="true" aria-describedby="tfa_codes_pin-error" @enderror>
                @error('tfa_codes_pin') <div class="error-text" id="tfa_codes_pin-error">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn btn-ghost btn-block">Buat Kode Cadangan Baru</button>
        </form>
        <form action="{{ route('two-factor.destroy') }}" method="POST" onsubmit="return confirm('Matikan verifikasi dua langkah?')">
            @csrf
            @method('DELETE')
            <div class="field">
                <label class="label" for="tfa_off_pin">PIN saat ini</label>
                <input class="input input-pin @error('tfa_off_pin') is-invalid @enderror" type="password" name="tfa_off_pin" id="tfa_off_pin"
                       inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••" autocomplete="current-password"
                       @error('tfa_off_pin') aria-invalid="true" aria-describedby="tfa_off_pin-error" @enderror>
                @error('tfa_off_pin') <div class="error-text" id="tfa_off_pin-error">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn btn-danger btn-block">Matikan 2FA</button>
        </form>
    @elseif ($tfaSetup)
        @php $tfaUri = \App\Support\Totp::uri($tfaSetup, $user->phone); @endphp
        <p class="hint menu-note">1. Scan QR ini dengan Google Authenticator, Microsoft Authenticator, atau aplikasi sejenis. Di HP ini, ketuk <a href="{{ $tfaUri }}">buka di aplikasi authenticator</a>, atau ketik kuncinya manual.</p>
        <img src="{{ (new \chillerlan\QRCode\QRCode)->render($tfaUri) }}" alt="QR untuk aplikasi authenticator" width="200" height="200"
             style="background: #fff; padding: 8px; border-radius: 12px; display: block; margin: 8px auto">
        <p class="hint" style="text-align: center; font-family: monospace; word-break: break-all">{{ trim(chunk_split($tfaSetup, 4, ' ')) }}</p>
        <form action="{{ route('two-factor.confirm') }}" method="POST">
            @csrf
            <div class="field">
                <label class="label" for="tfa_code">2. Kode 6 digit dari aplikasi</label>
                <input class="input input-pin @error('tfa_code') is-invalid @enderror" type="text" name="tfa_code" id="tfa_code"
                       inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="123456" autocomplete="one-time-code"
                       @error('tfa_code') aria-invalid="true" aria-describedby="tfa_code-error" @enderror>
                @error('tfa_code') <div class="error-text" id="tfa_code-error">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn btn-block">Aktifkan 2FA</button>
        </form>
        <form action="{{ route('two-factor.cancel') }}" method="POST" style="margin-top: 10px">
            @csrf
            <button type="submit" class="btn btn-ghost btn-block">Batal</button>
        </form>
    @else
        <p class="hint menu-note">Tambahan pengaman: selain PIN, masuk juga butuh kode 6 digit dari aplikasi authenticator di HP-mu. Kode berganti tiap 30 detik dan tidak butuh internet atau SMS.</p>
        <form action="{{ route('two-factor.start') }}" method="POST">
            @csrf
            <div class="field">
                <label class="label" for="tfa_pin">PIN saat ini</label>
                <input class="input input-pin @error('tfa_pin') is-invalid @enderror" type="password" name="tfa_pin" id="tfa_pin"
                       inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••" autocomplete="current-password"
                       @error('tfa_pin') aria-invalid="true" aria-describedby="tfa_pin-error" @enderror>
                @error('tfa_pin') <div class="error-text" id="tfa_pin-error">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn btn-block">Siapkan 2FA</button>
        </form>
    @endif
    </div>
</details>

<details class="menu-details">
    <summary class="list-item">
        <span class="cat-icon" aria-hidden="true"><x-icon name="wallet" /></span>
        <span class="list-body"><span class="list-title">Masuk dengan Wallet Solana</span>
            <span class="list-sub">{{ $user->solana_address ? 'Tertaut: '.\Illuminate\Support\Str::limit($user->solana_address, 8, '').'…'.substr($user->solana_address, -4) : 'Belum ditautkan' }}</span></span>
        <x-icon name="chevron-right" size="18" class="menu-chevron" />
    </summary>
    <div class="menu-body">
    <p class="hint menu-note"><strong>Sakuria tidak akan pernah meminta seed phrase (12/24 kata) atau private key wallet-mu.</strong> Siapa pun yang memintanya, termasuk yang mengaku dari Sakuria, adalah penipu.</p>
    @if ($user->solana_address)
        <p class="hint menu-note">Kamu bisa masuk dengan menandatangani pesan di wallet ini. PIN tetap dipakai untuk layar kunci dan konfirmasi.</p>

        <form action="{{ route('wallet.receive') }}" method="POST" style="margin-top: 12px">
            @csrf
            @method('PUT')
            <p class="hint">
                <strong>Terima kiriman crypto: {{ $user->solana_receive ? 'aktif' : 'mati' }}.</strong>
                {{ $user->solana_receive
                    ? 'Pengguna lain bisa mengirim SOL, USDC, atau USDT ke wallet ini lewat nomor HP-mu, dan mereka akan melihat alamat wallet-mu.'
                    : 'Kalau diaktifkan, pengguna lain bisa mengirim SOL, USDC, atau USDT ke wallet ini lewat nomor HP-mu. Alamat wallet-mu akan terlihat oleh pengirim.' }}
            </p>
            <button type="submit" class="btn btn-ghost btn-block" aria-pressed="{{ $user->solana_receive ? 'true' : 'false' }}">
                {{ $user->solana_receive ? 'Matikan Terima Kiriman Crypto' : 'Aktifkan Terima Kiriman Crypto' }}
            </button>
        </form>

        <form action="{{ route('wallet.unlink') }}" method="POST" style="margin-top: 12px"
              onsubmit="return confirm('Lepas wallet ini? Kamu tidak bisa masuk dengan wallet lagi sampai menautkannya ulang.')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-block">Lepas Wallet</button>
        </form>
    @else
        <p class="hint menu-note">Tautkan wallet (Phantom, Solflare, dan lainnya) agar bisa masuk tanpa mengetik nomor HP dan PIN. Kamu hanya menandatangani pesan: tidak ada transaksi, biaya, atau akses ke dana.</p>
        <div class="field" style="margin-top: 12px">
            <label class="label" for="wallet_pin">PIN saat ini</label>
            <input class="input input-pin" type="password" id="wallet_pin" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                   placeholder="••••••" autocomplete="current-password" aria-describedby="wallet-error">
        </div>
        <div class="error-text" id="wallet-error" role="alert"></div>
        <button type="button" class="btn btn-ghost btn-block" id="wallet-link"><x-icon name="wallet" size="18" /> Tautkan Wallet</button>

        @include('partials.solana-sign')
        <script>
            document.getElementById('wallet-link').addEventListener('click', async function () {
                var btn = this, err = document.getElementById('wallet-error'), pin = document.getElementById('wallet_pin');
                err.textContent = '';
                if (!/^[0-9]{6}$/.test(pin.value)) { err.textContent = 'Masukkan PIN 6 digit untuk konfirmasi.'; pin.focus(); return; }
                btn.disabled = true;
                try {
                    location.href = (await sakuriaSolana('link', '{{ route('wallet.link') }}', { pin: pin.value })).redirect;
                } catch (e) {
                    err.textContent = e.message;
                    btn.disabled = false;
                }
            });
        </script>
    @endif
    </div>
</details>
<a href="{{ route('devices.index') }}" class="list-item">
    <span class="cat-icon" aria-hidden="true"><x-icon name="smartphone" /></span>
    <span class="list-body"><span class="list-title">Perangkat Masuk</span><span class="list-sub">Lihat dan keluarkan perangkat lain</span></span>
    <x-icon name="chevron-right" size="18" />
</a>
</div>

<div class="section-head"><h2 class="section-title">Keuangan</h2></div>
<ul class="panel list">
    <li>
        <a href="{{ route('categories.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="tag" /></span>
            <span class="list-body"><span class="list-title">Kelola Kategori</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('budgets.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="banknote" /></span>
            <span class="list-body"><span class="list-title">Anggaran</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('reports.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="bar-chart" /></span>
            <span class="list-body"><span class="list-title">Laporan</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('goals.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="target" /></span>
            <span class="list-body"><span class="list-title">Target Tabungan</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('debts.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="banknote" /></span>
            <span class="list-body"><span class="list-title">Utang & Piutang</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('subscriptions.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="repeat" /></span>
            <span class="list-body"><span class="list-title">Langganan</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('events.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="tag" /></span>
            <span class="list-body"><span class="list-title">Acara</span><span class="list-sub">Total per #tagar, mis. #LiburanBali</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('recap.show') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="calendar" /></span>
            <span class="list-body"><span class="list-title">Rekap Tahunan</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('networth.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="trending-up" /></span>
            <span class="list-body"><span class="list-title">Kekayaan Bersih</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('calendar.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="calendar" /></span>
            <span class="list-body"><span class="list-title">Kalender Keuangan</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('favorites.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="heart" /></span>
            <span class="list-body"><span class="list-title">Transaksi Favorit</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('recurring.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="arrow-down-circle" /></span>
            <span class="list-body"><span class="list-title">Transaksi Berulang</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('transfers.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="arrow-left-right" /></span>
            <span class="list-body"><span class="list-title">Riwayat Transfer</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
</ul>

<div class="section-head"><h2 class="section-title">Data &amp; Tampilan</h2></div>
<ul class="panel list">
    <li>
        <a href="{{ route('transactions.export') }}" class="list-item" download>
            <span class="cat-icon" aria-hidden="true"><x-icon name="download" /></span>
            <span class="list-body"><span class="list-title">Unduh Semua Transaksi (CSV)</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('account.export') }}" class="list-item" download>
            <span class="cat-icon" aria-hidden="true"><x-icon name="download" /></span>
            <span class="list-body">
                <span class="list-title">Unduh Semua Data Akun (JSON)</span>
                <span class="list-sub">Akun, transaksi, transfer, target, langganan, crypto, dan profil</span>
            </span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <button type="button" id="theme-toggle" class="list-item menu-row theme-toggle" aria-pressed="false">
            <span class="cat-icon" aria-hidden="true"><x-icon name="moon" class="icon-moon" /><x-icon name="sun" class="icon-sun" /></span>
            <span class="list-body"><span class="list-title">Mode Gelap</span></span>
            <span class="list-sub" id="theme-state">Mati</span>
        </button>
    </li>
</ul>

<ul class="panel list" style="margin-top: 16px">
    <li>
        <a href="{{ route('guide') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="lightbulb" /></span>
            <span class="list-body"><span class="list-title">Kenali Fitur Sakuria</span><span class="list-sub">Panduan singkat semua fitur</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <form action="{{ route('logout') }}" method="POST" style="margin:0">
            @csrf
            <button type="submit" class="list-item menu-row is-danger">
                <span class="cat-icon expense" aria-hidden="true"><x-icon name="log-out" /></span>
                <span class="list-body"><span class="list-title">Keluar</span></span>
            </button>
        </form>
    </li>
</ul>

<p class="auth-switch"><a href="{{ route('terms') }}">Syarat &amp; Ketentuan</a> · <a href="{{ route('privacy') }}">Kebijakan Privasi</a></p>

<details class="panel menu-details danger-zone" @if ($errors->has('delete_pin')) open @endif>
    <summary class="list-item is-danger">
        <span class="cat-icon expense" aria-hidden="true"><x-icon name="trash" /></span>
        <span class="list-body"><span class="list-title">Hapus Akun</span></span>
        <x-icon name="chevron-right" size="18" class="menu-chevron" />
    </summary>
    <form action="{{ route('account.destroy') }}" method="POST" class="menu-body"
          onsubmit="return confirm('Hapus akun beserta SEMUA data keuanganmu? Ini tidak bisa dibatalkan.')">
        @csrf
        @method('DELETE')
        <p class="hint menu-note">Semua akun, transaksi, kategori, dan transfer milikmu akan dihapus permanen.</p>
        <div class="field">
            <label class="label" for="delete_pin">Masukkan PIN untuk konfirmasi</label>
            <input class="input input-pin @error('delete_pin') is-invalid @enderror" type="password" name="delete_pin" id="delete_pin"
                   inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••" autocomplete="current-password"
                   @error('delete_pin') aria-invalid="true" aria-describedby="delete_pin-error" @enderror>
            @error('delete_pin') <div class="error-text" id="delete_pin-error">{{ $message }}</div> @enderror
        </div>
        <button type="submit" class="btn btn-danger btn-block"><x-icon name="trash" size="18" /> Hapus Akun Saya</button>
    </form>
</details>

<script>
    (function () {
        var btn = document.getElementById('theme-toggle');
        var state = document.getElementById('theme-state');
        var root = document.documentElement;
        function sync() {
            var dark = root.getAttribute('data-theme') === 'dark';
            btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
            state.textContent = dark ? 'Aktif' : 'Mati';
        }
        sync();
        btn.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('uangku-theme', next); } catch (e) {}
            sync();
        });
    })();
</script>
@endsection
