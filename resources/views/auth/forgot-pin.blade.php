@extends('layouts.guest')

@section('title', 'Lupa PIN')

@section('content')
<h1 class="auth-title">Lupa PIN</h1>
<p class="page-sub">Masukkan email akunmu. Kami akan mengirim tautan untuk membuat PIN baru.</p>

<form action="{{ route('password.email') }}" method="POST" class="auth-form">
    @csrf
    <div class="field">
        <label class="label" for="email">Email</label>
        <input class="input @error('email') is-invalid @enderror" type="email" name="email" id="email"
               autocomplete="email" placeholder="nama@email.com" required autofocus
               value="{{ old('email') }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email') <div class="error-text" id="email-error">{{ $message }}</div> @enderror
    </div>

    <button type="submit" class="btn btn-block">Kirim Tautan</button>
</form>

<p class="auth-switch">Ingat PIN-mu? <a href="{{ route('login') }}">Masuk</a></p>
@endsection
