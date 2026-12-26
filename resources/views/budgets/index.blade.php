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

@if ($plan)
    <div class="section-head"><h2 class="section-title">Saran 50/30/20</h2></div>
    <section class="panel plan-card" aria-label="Saran anggaran 50/30/20">
        <p class="page-sub">Dari rata-rata pemasukan {{ $plan['months'] }} bulan terakhir <strong>{{ $rp($plan['income']) }}</strong> per bulan:</p>
        <ul class="summary-rows">
            <li><span>50% Kebutuhan <small class="label-opt">(makan, transport, tagihan)</small></span><span class="amount">{{ $rp($plan['needs']['limit']) }}</span></li>
            <li><span>30% Keinginan <small class="label-opt">(hiburan, belanja lain)</small></span><span class="amount">{{ $rp($plan['wants']['limit']) }}</span></li>
            <li><span>20% Tabungan</span><span class="amount is-income">{{ $rp($plan['savings']) }}</span></li>
        </ul>
        @php $over = $plan['needs']['spent'] > $plan['needs']['limit']; @endphp
        <p class="hint">Rata-rata kebutuhanmu {{ $rp($plan['needs']['spent']) }}{{ $over ? ', lebih dari jatah 50%.' : ', masih dalam jatah 50%.' }}</p>
        @if ($plan['needs']['categories']->isNotEmpty() || $plan['wants']['categories']->isNotEmpty())
            <form action="{{ route('budgets.apply') }}" method="POST"
                  onsubmit="return confirm('Ganti anggaran kategori dengan saran 50/30/20?')">
                @csrf
                <button type="submit" class="btn btn-block btn-ghost">Terapkan ke kategori</button>
            </form>
        @endif
    </section>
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
