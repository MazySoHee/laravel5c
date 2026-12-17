@extends('layouts.guest')

@section('title', 'Masukkan PIN')

@section('content')
<h1 class="auth-title">Halo, {{ auth()->user()->name }}</h1>
<p class="page-sub">Demi keamanan, masukkan PIN untuk melanjutkan.</p>

<form action="{{ route('lock.unlock') }}" method="POST" class="auth-form">
    @csrf
    <div class="field">
        <label class="label" for="pin">PIN</label>
        <input class="input input-pin @error('pin') is-invalid @enderror" type="password" name="pin" id="pin"
               inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="current-password" required autofocus
               placeholder="••••••" @error('pin') aria-invalid="true" aria-describedby="pin-error" @enderror>
        @error('pin') <div class="error-text" id="pin-error">{{ $message }}</div> @enderror
    </div>
    <button type="submit" class="btn btn-block">Buka</button>
</form>

{{-- Lupa PIN hanya untuk tamu, jadi pengguna harus keluar dulu --}}
<form action="{{ route('logout') }}" method="POST" class="auth-form">
    @csrf
    <p class="list-sub">Lupa PIN atau bukan kamu? Keluar, lalu pilih "Lupa PIN?" di halaman masuk.</p>
    <button type="submit" class="btn btn-ghost btn-block">Keluar</button>
</form>
@endsection
