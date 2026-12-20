@extends('layouts.app')

@section('title', 'Perangkat Masuk')
@section('back', route('profile'))

@section('content')
@if (! $tracked)
    <section class="panel">
        <div class="empty">
            <span class="empty-icon"><x-icon name="smartphone" size="26" /></span>
            <strong>Daftar perangkat tidak tersedia</strong>
            <span>Daftar ini butuh session yang disimpan di database (SESSION_DRIVER=database).</span>
        </div>
    </section>
@else
    <ul class="panel list" aria-label="Perangkat yang sedang masuk">
        @foreach ($devices as $device)
            <li class="list-item">
                <span class="cat-icon" aria-hidden="true"><x-icon :name="str_contains($device->name, 'Android') || str_contains($device->name, 'iPhone') ? 'smartphone' : 'laptop'" /></span>
                <span class="list-body">
                    <span class="list-title">{{ $device->name }}@if ($device->current) <strong>· Perangkat ini</strong>@endif</span>
                    <span class="list-sub">IP {{ $device->ip ?? '-' }} · aktif {{ $device->last->diffForHumans() }}</span>
                </span>
            </li>
        @endforeach
    </ul>

    <section class="panel" style="margin-top: 16px">
        <form action="{{ route('devices.destroy-others') }}" method="POST" class="menu-body"
              onsubmit="return confirm('Keluarkan semua perangkat lain dari akunmu?')">
            @csrf
            @method('DELETE')
            <p class="hint menu-note">Ada perangkat yang tidak kamu kenal? Keluarkan semua perangkat lain, lalu ganti PIN dan aktifkan 2FA.</p>
            <div class="field">
                <label class="label" for="devices_pin">PIN saat ini</label>
                <input class="input input-pin @error('devices_pin') is-invalid @enderror" type="password" name="devices_pin" id="devices_pin"
                       inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="••••••" autocomplete="current-password"
                       @error('devices_pin') aria-invalid="true" aria-describedby="devices_pin-error" @enderror>
                @error('devices_pin') <div class="error-text" id="devices_pin-error">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="btn btn-danger btn-block"><x-icon name="log-out" size="18" /> Keluarkan Perangkat Lain</button>
        </form>
    </section>
@endif
@endsection
