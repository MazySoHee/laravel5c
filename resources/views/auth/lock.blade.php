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

@if (\App\Models\Passkey::exists())
    <div class="auth-form" id="biometric-unlock" hidden>
        <div class="error-text" id="biometric-error" role="alert"></div>
        <button type="button" class="btn btn-ghost btn-block" id="biometric-btn"><x-icon name="fingerprint" size="18" /> Buka dengan sidik jari / Face ID</button>
    </div>
    @include('partials.webauthn')
    <script>
        (function () {
            if (!sakuriaBiometric.supported()) return; // tanpa dukungan, tombol tetap tersembunyi dan PIN tetap bisa dipakai
            var box = document.getElementById('biometric-unlock'), btn = document.getElementById('biometric-btn'), err = document.getElementById('biometric-error');
            box.hidden = false;
            btn.addEventListener('click', async function () {
                err.textContent = '';
                btn.disabled = true;
                try {
                    location.href = (await sakuriaBiometric.unlock('{{ route('lock.biometric.options') }}', '{{ route('lock.biometric') }}')).redirect;
                } catch (e) {
                    err.textContent = e.message;
                    btn.disabled = false;
                }
            });
        })();
    </script>
@endif

{{-- Lupa PIN hanya untuk tamu, jadi pengguna harus keluar dulu --}}
<form action="{{ route('logout') }}" method="POST" class="auth-form">
    @csrf
    <p class="hint">Lupa PIN atau bukan kamu? Keluar, lalu pilih "Lupa PIN?" di halaman masuk.</p>
    <button type="submit" class="btn btn-ghost btn-block">Keluar</button>
</form>
@endsection
