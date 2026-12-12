@extends('layouts.app')

@section('title', $account->name)
@section('back', route('accounts.index'))

@section('content')
@php $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.'); @endphp

@include('accounts._card', ['account' => $account, 'link' => false])

<section class="panel summary" aria-label="Ringkasan bulan ini" style="margin-top: 14px;">
    <div class="summary-label">Saldo</div>
    <div class="summary-value">{{ $rp($account->balance) }}</div>
    <span class="meter" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $summary['usedPct'] }}"
          aria-label="Terpakai {{ $summary['usedPct'] }} persen dari dana bulan ini">
        <span class="meter-fill" style="width: {{ $summary['usedPct'] }}%"></span>
    </span>
    <ul class="summary-rows">
        <li><span>Awal bulan</span><span class="amount">{{ $rp($summary['start']) }}</span></li>
        <li><span>Masuk bulan ini</span><span class="amount">{{ $rp($summary['in']) }}</span></li>
        <li><span>Keluar bulan ini <span class="t-muted">· {{ $summary['usedPct'] }}%</span></span><span class="amount">{{ $rp($summary['out']) }}</span></li>
    </ul>
</section>

<div class="pills">
    <a href="{{ route('accounts.edit', $account) }}" class="pill"><x-icon name="pencil" size="18" /> Ubah</a>
    <a href="{{ route('transfers.create') }}" class="pill"><x-icon name="repeat" size="18" /> Transfer</a>
    <a href="{{ route('transactions.index', ['account_id' => $account->id]) }}" class="pill"><x-icon name="list" size="18" /> Semua Riwayat</a>
</div>

<div class="section-head"><h2 class="section-title">Transaksi Terbaru</h2></div>
<section class="panel" aria-label="Transaksi akun ini">
    @if ($recent->isEmpty())
        <div class="empty"><span>Belum ada transaksi di akun ini.</span></div>
    @else
        <ul class="list">
            @foreach ($recent as $trx)
                <li>@include('transactions._item', ['trx' => $trx, 'showDate' => true])</li>
            @endforeach
        </ul>
    @endif
</section>
<p class="hint">Masuk & keluar termasuk transfer antar akun.</p>
@endsection
