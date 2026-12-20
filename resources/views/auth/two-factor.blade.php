@extends('layouts.guest')

@section('title', 'Verifikasi Dua Langkah')

@section('content')
<h1 class="auth-title">Verifikasi dua langkah</h1>
<p class="page-sub">Buka aplikasi authenticator, lalu masukkan kode 6 digit untuk Sakuria.</p>

<form action="{{ route('two-factor.challenge') }}" method="POST" class="auth-form">
    @csrf
    <div class="field">
        <label class="label" for="code">Kode</label>
        <input class="input input-pin @error('code') is-invalid @enderror" type="text" name="code" id="code"
               inputmode="numeric" maxlength="20" autocomplete="one-time-code" required autofocus
               placeholder="123456" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
        @error('code') <div class="error-text" id="code-error">{{ $message }}</div> @enderror
        <p class="hint">HP hilang? Masukkan salah satu kode cadangan (contoh: abcde-12345). Tiap kode hanya bisa dipakai sekali.</p>
    </div>
    <button type="submit" class="btn btn-block">Verifikasi</button>
</form>

<p class="auth-switch"><a href="{{ route('login') }}">Batal, kembali ke halaman masuk</a></p>
@endsection
