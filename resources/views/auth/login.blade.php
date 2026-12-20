@extends('layouts.guest')

@section('title', 'Masuk')

@section('content')
<h1 class="auth-title">Masuk</h1>
<p class="page-sub">Masukkan nomor HP dan PIN Anda.</p>

<form action="{{ route('login') }}" method="POST" class="auth-form">
    @csrf
    <div class="field">
        <label class="label" for="phone">Nomor HP</label>
        <input class="input @error('phone') is-invalid @enderror" type="tel" name="phone" id="phone"
               inputmode="numeric" autocomplete="tel" placeholder="08xxxxxxxxxx" required autofocus
               value="{{ old('phone') }}" @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
        @error('phone') <div class="error-text" id="phone-error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="pin">PIN</label>
        <input class="input input-pin @error('pin') is-invalid @enderror" type="password" name="pin" id="pin"
               inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="current-password" required
               placeholder="••••••" @error('pin') aria-invalid="true" aria-describedby="pin-error" @enderror>
        @error('pin') <div class="error-text" id="pin-error">{{ $message }}</div> @enderror
    </div>

    <label class="check">
        <input type="checkbox" name="remember" value="1"> Ingat saya
    </label>
    <p class="list-sub"><a href="{{ route('password.request') }}">Lupa PIN?</a></p>

    <button type="submit" class="btn btn-block">Masuk</button>
</form>

<div class="auth-form">
    <p class="hint" style="text-align: center; margin-bottom: 10px">atau</p>
    <button type="button" class="btn btn-ghost btn-block" id="wallet-login"><x-icon name="wallet" size="18" /> Masuk dengan Wallet Solana</button>
    <div class="error-text" id="wallet-error" role="alert"></div>
    <p class="hint">Untuk wallet yang sudah ditautkan di menu Saya. Kamu hanya menandatangani pesan, tidak ada transaksi atau biaya.</p>
    <p class="hint"><strong>Sakuria tidak akan pernah meminta seed phrase (12/24 kata) atau private key wallet-mu.</strong> Siapa pun yang memintanya, termasuk yang mengaku dari Sakuria, adalah penipu.</p>
</div>

@include('partials.solana-sign')
<script>
    document.getElementById('wallet-login').addEventListener('click', async function () {
        var btn = this, err = document.getElementById('wallet-error');
        btn.disabled = true; err.textContent = '';
        try {
            location.href = (await sakuriaSolana('login', '{{ route('wallet.login') }}')).redirect;
        } catch (e) {
            err.textContent = e.message;
            btn.disabled = false;
        }
    });
</script>

<p class="auth-switch">Belum punya akun? <a href="{{ route('register') }}">Daftar</a></p>
@endsection
