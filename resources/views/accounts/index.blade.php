@extends('layouts.app')

@section('title', 'Kartu Saya')

@section('content')
@php $totalSaldo = $accounts->sum('balance'); @endphp

<section class="hero" aria-label="Total saldo">
    <div class="hero-label">Total saldo dari {{ $accounts->count() }} akun</div>
    <div class="hero-value">{{ $totalSaldo < 0 ? '-' : '' }}Rp {{ number_format(abs($totalSaldo), 0, ',', '.') }}</div>

    <nav class="hero-actions" aria-label="Aksi akun">
        @foreach ([
            [route('accounts.create'), 'plus', 'Tambah Akun'],
            [route('transfers.create'), 'repeat', 'Transfer'],
            [route('user-transfers.index'), 'arrow-left-right', 'Kirim ke Pengguna'],
            [route('crypto.index'), 'trending-up', 'Crypto'],
        ] as [$url, $icon, $label])
            <a href="{{ $url }}" class="hero-action">
                <span class="hero-action-icon" aria-hidden="true"><x-icon :name="$icon" size="24" /></span>
                {{ $label }}
            </a>
        @endforeach
    </nav>
</section>

<a href="{{ route('crypto.index') }}" class="panel budget-alert">
    <x-icon name="trending-up" size="20" />
    <span class="list-body">
        <span class="list-title">Aset Crypto</span>
        <span class="list-sub">{{ $cryptoCount ? "{$cryptoCount} aset · tidak termasuk total saldo" : 'Catat koin yang kamu punya' }}</span>
    </span>
    @if ($cryptoCount)
        <span class="amount money">Rp {{ number_format($cryptoValue, 0, ',', '.') }}</span>
    @endif
    <x-icon name="chevron-right" size="18" />
</a>

<div class="section-head"><h2 class="section-title">Ketuk kartu untuk detail</h2></div>

@if ($accounts->isEmpty())
    <section class="panel empty">
        <span class="empty-icon"><x-icon name="wallet" size="26" /></span>
        <strong>Belum ada akun</strong>
        <span>Buat kartu pertama Anda (cash, bank, atau e-wallet).</span>
    </section>
@else
    <div class="wstack">
        @foreach ($accounts as $account)
            @include('accounts._card', ['account' => $account])
        @endforeach
    </div>
@endif
@endsection
