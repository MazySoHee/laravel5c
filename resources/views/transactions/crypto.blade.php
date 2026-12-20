@extends('layouts.app')

@section('title', 'Riwayat Crypto')

@section('content')
@php
    $qty = fn ($q) => rtrim(rtrim(number_format(abs((float) $q), 9, ',', '.'), '0'), ',');
    $symbol = fn ($coin) => \App\Models\CryptoHolding::COINS[$coin][0] ?? strtoupper($coin);
@endphp

@include('transactions._tabs')

<form method="GET" action="{{ route('transactions.crypto') }}" class="field" style="display: flex; gap: 8px; align-items: end">
    <div style="flex: 1">
        <label class="label" for="c-month">Bulan</label>
        <input class="input" type="month" id="c-month" name="month" value="{{ $month->format('Y-m') }}">
    </div>
    <button type="submit" class="btn">Tampilkan</button>
</form>

{{-- Ringkasan masuk/keluar per koin (SOL uji coba devnet tidak dihitung) --}}
@if ($summary)
    <section class="panel" aria-label="Ringkasan crypto bulan ini" style="margin-bottom: 12px">
        <ul class="list">
            @foreach ($summary as $coin => $s)
                <li class="list-item">
                    <span class="list-body"><span class="list-title">{{ $symbol($coin) }}</span></span>
                    <span class="amount is-income" style="text-align: right"><span class="chip-label" style="display: block">Masuk</span>+{{ $qty($s['in'] ?? 0) }}</span>
                    <span class="amount is-expense" style="text-align: right; min-width: 64px"><span class="chip-label" style="display: block">Keluar</span>-{{ $qty($s['out'] ?? 0) }}</span>
                </li>
            @endforeach
        </ul>
    </section>
@endif

<section class="panel" aria-label="Daftar pergerakan crypto">
    @if ($entries->isEmpty())
        <div class="empty">
            <span class="empty-icon"><x-icon name="inbox" size="26" /></span>
            <strong>Belum ada pergerakan crypto bulan ini</strong>
            <span>
                Kiriman crypto antar pengguna dan keluar/masuk wallet Solana yang kamu pantau akan muncul di sini.
                @unless ($hasWallets) <a href="{{ route('crypto.index') }}">Pantau wallet</a> @endunless
            </span>
        </div>
    @else
        <ul class="list">
            @foreach ($entries->groupBy(fn ($e) => $e['at']->toDateString()) as $date => $items)
                <li>
                    <h3 class="list-date">{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('l, d F Y') }}</h3>
                    <ul class="list">
                        @foreach ($items as $e)
                            @php $out = str_starts_with($e['amount'], '-'); @endphp
                            <li>
                                <div class="list-item">
                                    <span class="cat-icon transfer" aria-hidden="true"><x-icon name="{{ $out ? 'arrow-up-circle' : 'arrow-down-circle' }}" size="20" /></span>
                                    <span class="list-body">
                                        <span class="list-title">{{ $e['title'] }}</span>
                                        <span class="list-sub">
                                            {{ $e['at']->format('H:i') }} ·
                                            @if ($e['url'])
                                                <a href="{{ $e['url'] }}" target="_blank" rel="noopener">{{ $e['sub'] }}</a>
                                            @else
                                                {{ $e['sub'] }}
                                            @endif
                                        </span>
                                    </span>
                                    <span class="amount {{ $out ? 'is-expense' : 'is-income' }}">{{ $out ? '-' : '+' }}{{ $qty($e['amount']) }} {{ $symbol($e['coin']) }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    @endif
</section>

@if ($hasWallets)
    <p class="hint" style="margin-top: 10px">Transaksi wallet dibaca dari blockchain dan diperbarui paling lama tiap 5 menit. SOL keluar sudah termasuk biaya jaringan.</p>
@endif
@endsection
