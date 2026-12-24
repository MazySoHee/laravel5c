@extends('layouts.app')

@php
    [$symbol, $name] = \App\Models\CryptoHolding::COINS[$coin];
    $rp = fn ($n) => 'Rp ' . number_format($n, $n < 1000 ? 2 : 0, ',', '.');
@endphp

@section('title', $name)
@section('back', route('crypto.index'))

@section('content')
<section class="panel" style="padding: 16px" aria-label="Harga {{ $name }}">
    <div class="coin-head">
        <x-coin-logo :coin="$coin" size="40" />
        <span class="list-body">
            <span class="list-title">{{ $symbol }}</span>
            <span class="list-sub">{{ $name }}</span>
        </span>
    </div>
    @include('crypto._chart', ['coin' => $coin, 'symbol' => $symbol, 'price' => $price])
</section>

<div class="section-head"><h2 class="section-title">Posisi Kamu</h2></div>
<section class="panel">
    @if ($qty !== null)
        <div class="list-item" style="border: 0">
            <span class="list-body">
                <span class="list-title">{{ rtrim(rtrim(number_format((float) $qty, 8, ',', '.'), '0'), ',') }} {{ $symbol }}</span>
                <span class="list-sub">Catatan manual + wallet yang dipantau</span>
            </span>
            <span class="amount">{{ $value === null ? '–' : 'Rp ' . number_format($value, 0, ',', '.') }}</span>
        </div>
    @else
        <div class="empty">
            <strong>Kamu belum punya {{ $symbol }}</strong>
            <span><a href="{{ route('crypto.create') }}">Catat aset crypto</a> atau pantau wallet di halaman Aset Crypto.</span>
        </div>
    @endif
</section>

<div class="section-head"><h2 class="section-title">Peringatan Harga</h2></div>
<section class="panel" style="padding: 16px">
    @if ($alerts->isNotEmpty())
        <ul class="list passkey-list" aria-label="Peringatan harga {{ $symbol }}">
            @foreach ($alerts as $alert)
                <li class="list-item">
                    <span class="cat-icon" aria-hidden="true"><x-icon :name="$alert->direction === 'above' ? 'trending-up' : 'arrow-down-circle'" /></span>
                    <span class="list-body">
                        <span class="list-title">{{ $alert->direction === 'above' ? 'Naik ke' : 'Turun ke' }} Rp {{ number_format($alert->price, 0, ',', '.') }}</span>
                        <span class="list-sub">{{ $alert->triggered_at ? 'Tercapai '.$alert->triggered_at->diffForHumans() : 'Aktif' }}</span>
                    </span>
                    <form action="{{ route('price-alerts.destroy', $alert) }}" method="POST">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="icon-btn is-danger" aria-label="Hapus peringatan {{ $alert->label() }}"><x-icon name="trash" size="18" /></button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
    <form action="{{ route('price-alerts.store', $coin) }}" method="POST">
        @csrf
        <div class="field">
            <span class="label" id="direction-label">Beri tahu saat harga {{ $symbol }}</span>
            <div class="chips-wrap" role="radiogroup" aria-labelledby="direction-label">
                @foreach (['above' => 'Naik ke', 'below' => 'Turun ke'] as $value => $text)
                    <input type="radio" name="direction" id="dir_{{ $value }}" value="{{ $value }}" @checked(old('direction', 'above') === $value)>
                    <label for="dir_{{ $value }}" class="choice">{{ $text }}</label>
                @endforeach
            </div>
        </div>
        <div class="field">
            <label class="label" for="alert_price">Harga (Rp)</label>
            <input class="input @error('price') is-invalid @enderror" type="number" id="alert_price" name="price" step="any" min="0" inputmode="decimal"
                   value="{{ old('price') }}" placeholder="{{ $price ? number_format($price, 0, '', '') : '' }}" required
                   @error('price') aria-invalid="true" aria-describedby="alert-price-error" @enderror>
            @error('price') <div class="error-text" id="alert-price-error">{{ $message }}</div> @enderror
        </div>
        <button type="submit" class="btn btn-ghost btn-block"><x-icon name="bell" size="18" /> Buat Peringatan</button>
        <p class="hint">Dicek setiap kali Beranda dibuka, dan tiap 5 menit bila penjadwal berjalan (dikirim juga ke email terverifikasi).</p>
    </form>
</section>
@endsection
