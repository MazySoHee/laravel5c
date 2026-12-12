@extends('layouts.app')

@section('title', 'Beranda · UangKu')

@section('content')
@php
    $netMonth = $monthlyIncome - $monthlyExpense;
    $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
@endphp

<header class="home-head">
    <div>
        <div class="home-hello">Halo, {{ auth()->user()->name }}</div>
        <h1 class="home-title">Dompetku</h1>
    </div>
    <div class="head-actions">
        <button type="button" class="round-btn" id="money-toggle" aria-label="Sembunyikan saldo" aria-pressed="false">
            <x-icon name="eye" size="20" />
        </button>
        <a href="{{ route('profile') }}" class="round-btn" aria-label="Profil"><x-icon name="user" size="20" /></a>
    </div>
</header>

<section class="panel summary" aria-label="Ringkasan saldo">
    <div class="summary-label">Total Saldo</div>
    <div class="summary-value money">{{ $rp($totalBalance) }}</div>
    <ul class="summary-rows">
        <li><span>Masuk {{ now()->translatedFormat('F') }}</span><span class="amount is-income money">{{ $rp($monthlyIncome) }}</span></li>
        <li><span>Keluar {{ now()->translatedFormat('F') }}</span><span class="amount is-expense money">{{ $rp($monthlyExpense) }}</span></li>
        <li><span>Selisih</span><span class="amount money">{{ $rp($netMonth) }}</span></li>
    </ul>
</section>

<nav class="pills" aria-label="Aksi cepat">
    <a href="{{ route('transactions.create', ['type' => 'income']) }}" class="pill"><x-icon name="arrow-up-circle" size="18" class="is-income" /> Pemasukan</a>
    <a href="{{ route('transactions.create', ['type' => 'expense']) }}" class="pill"><x-icon name="arrow-down-circle" size="18" class="is-expense" /> Pengeluaran</a>
    <a href="{{ route('transfers.create') }}" class="pill"><x-icon name="repeat" size="18" /> Transfer</a>
    <a href="{{ route('reports.index') }}" class="pill"><x-icon name="bar-chart" size="18" /> Laporan</a>
</nav>

{{-- Peringatan anggaran --}}
@php
    $over = $budgetStates['over'] ?? 0;
    $warn = $budgetStates['warn'] ?? 0;
@endphp
<a href="{{ route('budgets.index') }}" class="panel budget-alert {{ $over ? 'is-over' : ($warn ? 'is-warn' : '') }}">
    <x-icon :name="$over || $warn ? 'alert-circle' : 'target'" size="20" />
    <span class="list-body">
        @if ($over || $warn)
            <span class="list-title">
                {{ collect([$over ? "$over anggaran terlampaui" : null, $warn ? "$warn hampir habis" : null])->filter()->join(', ') }}
            </span>
            <span class="list-sub">Ketuk untuk melihat rincian anggaran</span>
        @elseif ($budgetStates->isNotEmpty())
            <span class="list-title">Semua anggaran aman</span>
            <span class="list-sub">Ketuk untuk melihat rincian</span>
        @else
            <span class="list-title">Atur anggaran bulanan</span>
            <span class="list-sub">Dapat peringatan sebelum pengeluaran kebablasan</span>
        @endif
    </span>
    <x-icon name="chevron-right" size="18" />
</a>

<div class="section-head">
    <h2 class="section-title">Kartu Saya</h2>
    <a href="{{ route('accounts.index') }}" class="link">Lihat semua</a>
</div>
@if ($accounts->isEmpty())
    <a href="{{ route('accounts.create') }}" class="panel budget-alert">
        <x-icon name="plus" size="20" />
        <span class="list-body"><span class="list-title">Tambah kartu pertama</span><span class="list-sub">Cash, rekening bank, atau e-wallet</span></span>
    </a>
@else
    <div class="wstack">
        @foreach ($accounts as $account)
            @include('accounts._card', ['account' => $account])
        @endforeach
    </div>
@endif

<div class="section-head">
    <h2 class="section-title">Transaksi Terbaru</h2>
    <a href="{{ route('transactions.index') }}" class="link">Lihat semua</a>
</div>

<section class="panel" aria-label="Transaksi terbaru">
    @if ($recentTransactions->isEmpty())
        <div class="empty">
            <span class="empty-icon"><x-icon name="inbox" size="26" /></span>
            <strong>Belum ada transaksi</strong>
            <span>Ketuk tombol + untuk mencatat transaksi pertama.</span>
        </div>
    @else
        <ul class="list">
            @foreach ($recentTransactions as $trx)
                <li>@include('transactions._item', ['trx' => $trx, 'showDate' => true])</li>
            @endforeach
        </ul>
    @endif
</section>

{{-- Sembunyikan / tampilkan nominal, diingat di browser --}}
<script>
    (function () {
        var btn = document.getElementById('money-toggle');
        var root = document.querySelector('.app-main');
        function apply(hidden) {
            root.classList.toggle('is-hidden-money', hidden);
            btn.setAttribute('aria-pressed', hidden ? 'true' : 'false');
            btn.setAttribute('aria-label', hidden ? 'Tampilkan saldo' : 'Sembunyikan saldo');
        }
        var hidden = false;
        try { hidden = localStorage.getItem('uangku-hide-money') === '1'; } catch (e) {}
        apply(hidden);
        btn.addEventListener('click', function () {
            hidden = !hidden;
            apply(hidden);
            try { localStorage.setItem('uangku-hide-money', hidden ? '1' : '0'); } catch (e) {}
        });
    })();
</script>
@endsection
