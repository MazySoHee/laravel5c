@extends('layouts.app')

@section('title', 'Kartu Saya')

@section('content')
@php $totalSaldo = $accounts->sum('balance'); @endphp

<section class="panel summary" aria-label="Total saldo">
    <div class="summary-label">Total saldo dari {{ $accounts->count() }} akun</div>
    <div class="summary-value">{{ $totalSaldo < 0 ? '-' : '' }}Rp {{ number_format(abs($totalSaldo), 0, ',', '.') }}</div>
</section>

<div class="pills">
    <a href="{{ route('accounts.create') }}" class="pill"><x-icon name="plus" size="18" /> Tambah Akun</a>
    <a href="{{ route('transfers.create') }}" class="pill"><x-icon name="repeat" size="18" /> Transfer</a>
    <a href="{{ route('user-transfers.index') }}" class="pill"><x-icon name="arrow-left-right" size="18" /> Kirim ke Pengguna</a>
</div>

<a href="{{ route('crypto.index') }}" class="panel budget-alert" style="margin-top: 14px">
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
