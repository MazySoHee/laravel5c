@extends('layouts.app')

@section('title', 'Anggaran ' . now()->translatedFormat('F Y'))
@section('back', route('dashboard'))

@section('content')
@php
    $rp = fn ($n) => 'Rp ' . number_format(abs($n), 0, ',', '.');
    $stateInfo = [
        'ok'   => ['check-circle', 'Aman'],
        'warn' => ['alert-circle', 'Hampir habis'],
        'over' => ['alert-circle', 'Terlampaui'],
    ];
@endphp

@if ($budgets->isEmpty())
    <section class="panel empty">
        <span class="empty-icon"><x-icon name="target" size="26" /></span>
        <strong>Belum ada anggaran</strong>
        <span>Pilih kategori pengeluaran di bawah, lalu isi "Anggaran per Bulan".</span>
    </section>
@else
    @php $totalPct = $totalLimit > 0 ? (int) round($totalSpent / $totalLimit * 100) : 0; @endphp
    <section class="panel wallet-card" aria-label="Total anggaran">
        <div class="mini-label">Terpakai dari total anggaran</div>
        <div class="hero-balance">{{ $rp($totalSpent) }}</div>
        <div class="mini-label">dari {{ $rp($totalLimit) }} · {{ $totalPct }}%</div>
    </section>

    <ul class="panel list" aria-label="Anggaran per kategori">
        @foreach ($budgets as $b)
            <li>
                <a href="{{ route('categories.edit', $b['category']) }}" class="list-item meter-row">
                    <span class="meter-head">
                        <span class="cat-icon expense" aria-hidden="true"><x-cat-icon :icon="$b['category']->icon" :label="$b['category']->name" /></span>
                        <span class="list-body">
                            <span class="list-title">{{ $b['category']->name }}</span>
                            <span class="list-sub">{{ $rp($b['spent']) }} dari {{ $rp($b['limit']) }}</span>
                        </span>
                        <span class="meter-state is-{{ $b['state'] }}">
                            <x-icon :name="$stateInfo[$b['state']][0]" size="16" /> {{ $stateInfo[$b['state']][1] }}
                        </span>
                    </span>
                    <span class="meter" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min($b['pct'], 100) }}"
                          aria-label="{{ $b['category']->name }} terpakai {{ $b['pct'] }} persen">
                        <span class="meter-fill is-{{ $b['state'] }}" style="width: {{ min($b['pct'], 100) }}%"></span>
                    </span>
                    <span class="meter-foot">
                        <span>{{ $b['pct'] }}% terpakai</span>
                        <span class="{{ $b['left'] < 0 ? 'is-expense' : '' }}">
                            {{ $b['left'] < 0 ? 'Lebih ' . $rp($b['left']) : 'Sisa ' . $rp($b['left']) }}
                        </span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
@endif

@if ($unbudgeted->isNotEmpty())
    <div class="section-head">
        <h2 class="section-title">Belum ada anggaran</h2>
    </div>
    <ul class="panel list">
        @foreach ($unbudgeted as $category)
            <li>
                <a href="{{ route('categories.edit', $category) }}" class="list-item"
                   aria-label="Atur anggaran {{ $category->name }}">
                    <span class="cat-icon" aria-hidden="true"><x-cat-icon :icon="$category->icon" :label="$category->name" /></span>
                    <span class="list-body">
                        <span class="list-title">{{ $category->name }}</span>
                        <span class="list-sub">Bulan ini {{ $rp($spent[$category->id] ?? 0) }}</span>
                    </span>
                    <span class="link">Atur</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
@endsection
