@extends('layouts.app')

@section('title', '#' . $event['label'])
@section('back', route('events.index'))

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.'); @endphp

<section class="panel summary">
    <div class="summary-label">Total pengeluaran acara</div>
    <div class="summary-value money">{{ $rp($event['expense']) }}</div>
    <ul class="summary-rows">
        <li><span>Transaksi</span><span class="amount">{{ $event['count'] }}</span></li>
        <li><span>Tanggal</span><span class="amount">{{ $event['first']->translatedFormat('j M Y') }}{{ $event['first']->isSameDay($event['last']) ? '' : ' – ' . $event['last']->translatedFormat('j M Y') }}</span></li>
        @if ($event['income'] > 0)
            <li><span>Pemasukan</span><span class="amount money is-income">+{{ $rp($event['income']) }}</span></li>
        @endif
    </ul>
</section>

@if ($byCategory->isNotEmpty())
    <div class="section-head"><h2 class="section-title">Per kategori</h2></div>
    <section class="panel chart-card">
        <ul class="hbars">
            @foreach ($byCategory as $row)
                <li>
                    <div class="hbar-meta">
                        <span><span aria-hidden="true"><x-cat-icon :icon="$row['category']?->icon" :label="$row['category']?->name" :size="16" /></span> {{ $row['category']?->name }}</span>
                        <span class="amount money">{{ $rp($row['total']) }}</span>
                    </div>
                    <div class="hbar-track" aria-hidden="true"><span class="hbar-fill" style="width: {{ max(round($row['total'] / $byCategory[0]['total'] * 100, 1), 1) }}%"></span></div>
                </li>
            @endforeach
        </ul>
    </section>
@endif

<div class="section-head"><h2 class="section-title">Transaksi</h2></div>
<ul class="panel list" aria-label="Transaksi acara ini">
    @foreach ($transactions as $trx)
        <li>@include('transactions._item', ['trx' => $trx, 'showDate' => true])</li>
    @endforeach
</ul>
@endsection
