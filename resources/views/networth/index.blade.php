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

<div class="section-head"><h2 class="section-title">Dana Darurat</h2></div>
<section class="panel emergency" aria-label="Dana darurat">
    @if ($emergency)
        @php
            $target = \App\Models\Transaction::EMERGENCY_TARGET;
            $pct = (int) min(100, round($emergency['months'] / $target * 100));
            $tone = ['safe' => 'is-ok', 'ok' => 'is-warn', 'low' => 'is-over'][$emergency['state']];
            $months = number_format($emergency['months'], 1, ',', '.');
        @endphp
        <div class="meter-head">
            <span class="list-body">
                <span class="list-title">Saldo cukup untuk <strong>{{ $months }} bulan</strong></span>
                <span class="list-sub">Rata-rata pengeluaran <span class="money">{{ $rp($emergency['monthly']) }}</span>/bulan ({{ $emergency['basis'] }} bulan terakhir)</span>
            </span>
        </div>
        <span class="meter" role="meter" aria-valuemin="0" aria-valuemax="{{ $target }}" aria-valuenow="{{ round($emergency['months'], 1) }}"
              aria-label="Dana darurat {{ $months }} dari {{ $target }} bulan">
            <span class="meter-fill {{ $tone }}" style="width: {{ max($pct, 2) }}%"></span>
        </span>
        <p class="meter-state {{ $tone }}">
            @if ($emergency['state'] === 'safe')
                <x-icon name="check-circle" size="16" /> <span>Aman, sudah {{ $target }} bulan atau lebih.</span>
            @else
                @php $gap = max(($emergency['state'] === 'low' ? \App\Models\Transaction::EMERGENCY_MIN : $target) * $emergency['monthly'] - max($emergency['balance'], 0), 0); @endphp
                <x-icon name="alert-circle" size="16" />
                <span>{{ $emergency['state'] === 'low' ? 'Masih kurang dari '.\App\Models\Transaction::EMERGENCY_MIN.' bulan.' : 'Sudah cukup, idealnya '.$target.' bulan.' }}
                Tambah <span class="money">{{ $rp($gap) }}</span> untuk mencapai {{ $emergency['state'] === 'low' ? \App\Models\Transaction::EMERGENCY_MIN : $target }} bulan.</span>
            @endif
        </p>
    @else
        <p class="hint" style="margin: 0">Belum ada pengeluaran di 3 bulan terakhir, jadi lama dana darurat belum bisa dihitung.</p>
    @endif
</section>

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
