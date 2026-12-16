@extends('layouts.guest')

@section('title', 'Daftar')

@section('content')
<h1 class="auth-title">Buat Akun</h1>
<p class="page-sub">Daftar dengan nomor HP dan buat PIN 6 digit.</p>

<form action="{{ route('register') }}" method="POST" class="auth-form">
    @csrf
    <div class="field">
        <label class="label" for="name">Nama</label>
        <input class="input @error('name') is-invalid @enderror" type="text" name="name" id="name"
               autocomplete="name" required autofocus value="{{ old('name') }}"
               @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
        @error('name') <div class="error-text" id="name-error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="phone">Nomor HP</label>
        <input class="input @error('phone') is-invalid @enderror" type="tel" name="phone" id="phone"
               inputmode="numeric" autocomplete="tel" placeholder="08xxxxxxxxxx" required
               value="{{ old('phone') }}" @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
        @error('phone') <div class="error-text" id="phone-error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="email">Email</label>
        <input class="input @error('email') is-invalid @enderror" type="email" name="email" id="email"
               autocomplete="email" placeholder="nama@email.com" required aria-describedby="email-hint"
               value="{{ old('email') }}" @error('email') aria-invalid="true" @enderror>
        <div class="list-sub" id="email-hint">Dipakai untuk membuat PIN baru jika kamu lupa PIN.</div>
        @error('email') <div class="error-text" id="email-error">{{ $message }}</div> @enderror
    </div>

    <div class="form-row">
        <div class="field">
            <label class="label" for="pin">PIN (6 angka)</label>
            <input class="input input-pin @error('pin') is-invalid @enderror" type="password" name="pin" id="pin"
                   inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="new-password" required
                   placeholder="••••••" @error('pin') aria-invalid="true" aria-describedby="pin-error" @enderror>
        </div>
        <div class="field">
            <label class="label" for="pin_confirmation">Ulangi PIN</label>
            <input class="input input-pin" type="password" name="pin_confirmation" id="pin_confirmation"
                   inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="new-password" required
                   placeholder="••••••">
        </div>
    </div>
    @error('pin') <div class="error-text field" id="pin-error">{{ $message }}</div> @enderror

    <p class="list-sub">Dengan mendaftar, kamu menyetujui <a href="{{ route('terms') }}">Syarat &amp; Ketentuan</a> dan <a href="{{ route('privacy') }}">Kebijakan Privasi</a> Sakuria.</p>
    <button type="submit" class="btn btn-block">Daftar</button>
</form>

<p class="auth-switch">Sudah punya akun? <a href="{{ route('login') }}">Masuk</a></p>
@endsection
