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
@endsection
