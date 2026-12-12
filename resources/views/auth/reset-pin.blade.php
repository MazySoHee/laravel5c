@extends('layouts.guest')

@section('title', 'Buat PIN Baru')

@section('content')
<h1 class="auth-title">Buat PIN Baru</h1>

<form action="{{ route('password.update') }}" method="POST" class="auth-form">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">

    <div class="field">
        <label class="label" for="email">Email</label>
        <input class="input @error('email') is-invalid @enderror" type="email" name="email" id="email"
               autocomplete="email" required value="{{ old('email', $email) }}"
               @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email') <div class="error-text" id="email-error">{{ $message }}</div> @enderror
    </div>

    <div class="form-row">
        <div class="field">
            <label class="label" for="pin">PIN baru (6 angka)</label>
            <input class="input input-pin @error('pin') is-invalid @enderror" type="password" name="pin" id="pin"
                   inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="new-password" required autofocus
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

    <button type="submit" class="btn btn-block">Simpan PIN</button>
</form>
@endsection
