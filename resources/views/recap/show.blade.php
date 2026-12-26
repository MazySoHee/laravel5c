@extends('layouts.app')

@section('title', 'Rekap ' . $year)
@section('back', route('reports.index'))

@section('content')
@php
    $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
    $monthName = fn ($m) => \Illuminate\Support\Carbon::create($year, $m, 1)->translatedFormat('F');
@endphp

<nav class="panel month-nav" aria-label="Pilih tahun">
    <a href="{{ route('recap.show', $year - 1) }}" class="icon-btn" aria-label="Tahun sebelumnya"><x-icon name="chevron-left" /></a>
    <h2 class="section-title">{{ $year }}</h2>
    @if ($year < now()->year)
        <a href="{{ route('recap.show', $year + 1) }}" class="icon-btn" aria-label="Tahun berikutnya"><x-icon name="chevron-right" /></a>
    @else
        <span class="icon-btn" aria-hidden="true" style="visibility: hidden"></span>
    @endif
</nav>

@if (! $recap)
    <section class="panel"><div class="empty"><span class="empty-icon"><x-icon name="calendar" size="26" /></span>
        <span>Belum ada transaksi di tahun {{ $year }}.</span></div></section>
@else
    <section class="recap-hero">
        <span class="recap-kicker">Tahun {{ $year }} kamu</span>
        <strong class="recap-big">{{ number_format($recap['count'], 0, ',', '.') }} transaksi</strong>
        <span>dicatat dalam {{ $recap['days'] }} hari{{ $year === now()->year ? ' sejauh ini' : '' }}.</span>
        @if ($recap['savedPct'] !== null)
            <span class="recap-line">
                @if ($recap['saved'] >= 0)
                    Kamu menyisihkan <strong class="money">{{ $rp($recap['saved']) }}</strong>, atau {{ $recap['savedPct'] }}% dari pemasukan.
                @else
                    Pengeluaran melebihi pemasukan sebesar <strong class="money">{{ $rp(-$recap['saved']) }}</strong>.
                @endif
            </span>
        @endif
    </section>

    <div class="recap-grid">
        <div class="panel recap-stat"><span class="list-sub">Pemasukan</span><strong class="amount money is-income">{{ $rp($recap['income']) }}</strong></div>
        <div class="panel recap-stat">
            <span class="list-sub">Pengeluaran</span><strong class="amount money is-expense">{{ $rp($recap['expense']) }}</strong>
            @if ($recap['prevExpense'] > 0)
                @php $diff = (int) round(($recap['expense'] - $recap['prevExpense']) / $recap['prevExpense'] * 100); @endphp
                <span class="chip-delta {{ $diff > 0 ? 'is-down' : 'is-up' }}">{{ $diff > 0 ? 'Naik' : 'Turun' }} {{ abs($diff) }}% dari {{ $year - 1 }}</span>
            @endif
        </div>
    </div>

    @if ($recap['topMonth'])
        @php $max = max($recap['months']->max(), 1); @endphp
        <div class="section-head"><h2 class="section-title">Bulan paling boros</h2></div>
        <section class="panel chart-card">
            <p class="recap-line" style="margin-top: 0"><strong>{{ $monthName($recap['topMonth']) }}</strong> dengan pengeluaran <span class="money">{{ $rp($recap['months'][$recap['topMonth']]) }}</span>.</p>
            <ol class="recap-months" aria-label="Pengeluaran per bulan">
                @foreach ($recap['months'] as $m => $total)
                    <li title="{{ $monthName($m) }}: {{ $rp($total) }}" aria-label="{{ $monthName($m) }}: {{ $rp($total) }}">
                        <span class="recap-col"><span class="recap-bar {{ $m === $recap['topMonth'] ? 'is-top' : '' }}" style="height: {{ max(round($total / $max * 100), $total > 0 ? 4 : 1) }}%"></span></span>
                        <span class="recap-mlabel" aria-hidden="true">{{ mb_substr($monthName($m), 0, 1) }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($recap['categories']->isNotEmpty())
        <div class="section-head"><h2 class="section-title">Kategori terbesar</h2></div>
        <section class="panel chart-card">
            <ul class="hbars">
                @foreach ($recap['categories'] as $row)
                    <li>
                        <div class="hbar-meta">
                            <span><span aria-hidden="true"><x-cat-icon :icon="$row['category']?->icon" :label="$row['category']?->name" :size="16" /></span> {{ $row['category']?->name ?? 'Tanpa kategori' }}</span>
                            <span class="amount money">{{ $rp($row['total']) }}</span>
                        </div>
                        <div class="hbar-track" aria-hidden="true"><span class="hbar-fill" style="width: {{ max(round($row['total'] / $recap['categories'][0]['total'] * 100, 1), 1) }}%"></span></div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($b = $recap['biggest'])
        <div class="section-head"><h2 class="section-title">Pengeluaran terbesar</h2></div>
        <ul class="panel list">
            <li>
                <a href="{{ route('transactions.edit', $b) }}" class="list-item">
                    <span class="cat-icon" aria-hidden="true"><x-cat-icon :icon="$b->category?->icon" :label="$b->category?->name" /></span>
                    <span class="list-body"><span class="list-title">{{ $b->description ?: $b->category?->name }}</span>
                        <span class="list-sub">{{ $b->category?->name }} · {{ $b->transaction_date->translatedFormat('j F Y') }}</span></span>
                    <span class="amount money is-expense">-{{ $rp($b->amount) }}</span>
                </a>
            </li>
        </ul>
    @endif
@endif
@endsection
