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

<form action="{{ route('email.update') }}" method="POST" class="panel form-card">
    @csrf
    @method('PUT')
    <h2 class="label">Email untuk lupa PIN</h2>
    @if (! $user->email)
        <p class="list-sub">Kamu belum punya email. Tanpa email, PIN yang terlupa tidak bisa dipulihkan.</p>
    @elseif ($user->hasVerifiedEmail())
        <p class="list-sub"><x-icon name="check-circle" size="16" /> Terverifikasi</p>
    @else
        <p class="list-sub">Belum diverifikasi. Buka tautan di email agar email ini bisa dipakai saat lupa PIN.</p>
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
    <form action="{{ route('verification.send') }}" method="POST">
        @csrf
        <button type="submit" class="btn btn-ghost btn-block">Kirim ulang email verifikasi</button>
    </form>
@endif

<form action="{{ route('pin.update') }}" method="POST" class="panel form-card">
    @csrf
    @method('PUT')
    <h2 class="label">Ganti PIN</h2>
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

<section class="panel form-card" aria-labelledby="wallet-title">
    <h2 class="label" id="wallet-title">Masuk dengan Wallet Solana</h2>
    @if ($user->solana_address)
        <p class="list-sub"><x-icon name="check-circle" size="16" /> Tertaut: {{ \Illuminate\Support\Str::limit($user->solana_address, 8, '') }}…{{ substr($user->solana_address, -4) }}</p>
        <p class="hint">Kamu bisa masuk dengan menandatangani pesan di wallet ini. PIN tetap dipakai untuk layar kunci dan konfirmasi.</p>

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
        <p class="hint">Tautkan wallet (Phantom, Solflare, dan lainnya) agar bisa masuk tanpa mengetik nomor HP dan PIN. Kamu hanya menandatangani pesan: tidak ada transaksi, biaya, atau akses ke dana.</p>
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
</section>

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
            <span class="cat-icon" aria-hidden="true"><x-icon name="target" /></span>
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
        <a href="{{ route('subscriptions.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="repeat" /></span>
            <span class="list-body"><span class="list-title">Langganan</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('recurring.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="repeat" /></span>
            <span class="list-body"><span class="list-title">Transaksi Berulang</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('transactions.export') }}" class="list-item" download>
            <span class="cat-icon" aria-hidden="true"><x-icon name="list" /></span>
            <span class="list-body"><span class="list-title">Unduh Semua Transaksi (CSV)</span></span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('account.export') }}" class="list-item" download>
            <span class="cat-icon" aria-hidden="true"><x-icon name="list" /></span>
            <span class="list-body">
                <span class="list-title">Unduh Semua Data Akun (JSON)</span>
                <span class="list-sub">Akun, transaksi, transfer, target, langganan, crypto, dan profil</span>
            </span>
            <x-icon name="chevron-right" size="18" />
        </a>
    </li>
    <li>
        <a href="{{ route('transfers.index') }}" class="list-item">
            <span class="cat-icon" aria-hidden="true"><x-icon name="repeat" /></span>
            <span class="list-body"><span class="list-title">Riwayat Transfer</span></span>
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

<div class="danger-zone">
    <form action="{{ route('account.destroy') }}" method="POST" class="panel form-card"
          onsubmit="return confirm('Hapus akun beserta SEMUA data keuanganmu? Ini tidak bisa dibatalkan.')">
        @csrf
        @method('DELETE')
        <h2 class="label">Hapus Akun</h2>
        <p class="list-sub">Semua akun, transaksi, kategori, dan transfer milikmu akan dihapus permanen.</p>
        <div class="field">
            <label class="label" for="delete_pin">Masukkan PIN untuk konfirmasi</label>
            <input class="input input-pin @error('delete_pin') is-invalid @enderror" type="password" name="delete_pin" id="delete_pin"
                   inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••" autocomplete="current-password"
                   @error('delete_pin') aria-invalid="true" aria-describedby="delete_pin-error" @enderror>
            @error('delete_pin') <div class="error-text" id="delete_pin-error">{{ $message }}</div> @enderror
        </div>
        <button type="submit" class="btn btn-danger btn-block"><x-icon name="trash" size="18" /> Hapus Akun Saya</button>
    </form>
</div>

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
