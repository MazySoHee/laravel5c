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

<p class="auth-switch">Belum punya akun? <a href="{{ route('register') }}">Daftar</a></p>
@endsection
