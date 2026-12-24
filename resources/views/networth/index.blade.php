@extends('layouts.app')

@section('title', 'Kekayaan Bersih')
@section('back', route('profile'))

@section('content')
@php
    $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
    $first = $history->first()['total'];
    $change = $total - $first;
    $max = max($history->max(fn ($h) => abs($h['total'])), 1);
@endphp

<section class="panel networth-hero">
    <span class="list-sub">Kekayaan bersih hari ini</span>
    <strong class="networth-total money {{ $total < 0 ? 'is-expense' : '' }}">{{ $rp($total) }}</strong>
    @if ($change != 0)
        <span class="chip-delta {{ $change > 0 ? 'is-up' : 'is-down' }}">
            {{ $change > 0 ? 'Naik' : 'Turun' }} <span class="money">{{ $rp(abs($change)) }}</span> sejak {{ $history->first()['at']->translatedFormat('F') }}
        </span>
    @endif
</section>

<div class="section-head"><h2 class="section-title">Rinciannya</h2></div>
<ul class="panel list" aria-label="Rincian kekayaan bersih">
    @foreach ([
        [route('accounts.index'), 'wallet', 'Saldo semua akun', 'Kas, bank, dompet digital', $cash, ''],
        [route('crypto.index'), 'trending-up', 'Crypto', $crypto['count'] ? 'Harga terbaru' : 'Belum ada aset', $crypto['value'], ''],
        [route('debts.index'), 'landmark', 'Piutang', 'Uang orang lain yang belum kembali', $receivable, 'is-income'],
        [route('debts.index'), 'landmark', 'Utang', 'Belum dibayar', -$payable, 'is-expense'],
    ] as [$url, $icon, $title, $sub, $value, $tone])
        <li>
            <a href="{{ $url }}" class="list-item">
                <span class="cat-icon" aria-hidden="true"><x-icon :name="$icon" /></span>
                <span class="list-body"><span class="list-title">{{ $title }}</span><span class="list-sub">{{ $sub }}</span></span>
                <span class="amount money {{ $value != 0 ? $tone : '' }}">{{ $value > 0 && $tone ? '+' : '' }}{{ $rp($value) }}</span>
            </a>
        </li>
    @endforeach
</ul>

<div class="section-head"><h2 class="section-title">6 bulan terakhir</h2></div>
<section class="panel chart-card">
    <ul class="hbars" aria-label="Kekayaan bersih akhir bulan">
        @foreach ($history as $h)
            <li>
                <div class="hbar-meta">
                    <span>{{ $loop->last ? 'Hari ini' : $h['at']->translatedFormat('F Y') }}</span>
                    <span class="amount money {{ $h['total'] < 0 ? 'is-expense' : '' }}">{{ $rp($h['total']) }}</span>
                </div>
                <div class="hbar-track" aria-hidden="true">
                    <span class="hbar-fill {{ $h['total'] < 0 ? '' : 'is-positive' }}" style="width: {{ max(round(abs($h['total']) / $max * 100, 1), 1) }}%"></span>
                </div>
            </li>
        @endforeach
    </ul>
    <p class="hint">Dihitung mundur dari transaksi dan utang-piutang. Crypto memakai harga sekarang di semua bulan.</p>
</section>
@endsection
