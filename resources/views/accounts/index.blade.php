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
</div>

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
