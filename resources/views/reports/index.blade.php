@extends('layouts.app')

@section('title', 'Laporan')
@section('back', route('dashboard'))

@section('content')
@php
    $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
    $net = $monthIncome - $monthExpense;
    $maxCat = max($byCategory->max('total') ?? 0, 1);
    $prevLabel = $prevMonth->translatedFormat('M');
    // Perubahan vs bulan lalu: [teks, kelas]. $upIsBad: naik itu buruk (pengeluaran) atau baik (pemasukan)
    $delta = function ($cur, $prev, $upIsBad = true) use ($prevLabel) {
        if ($prev <= 0) {
            return $cur > 0 ? ['baru, ' . $prevLabel . ' nihil', 't-muted'] : null;
        }
        $pct = (int) round(($cur - $prev) / $prev * 100);
        if ($pct === 0) {
            return ['sama dengan ' . $prevLabel, 't-muted'];
        }

        return [($pct > 0 ? 'naik ' : 'turun ') . abs($pct) . '% vs ' . $prevLabel, ($pct > 0) === $upIsBad ? 'is-expense' : 'is-income'];
    };
@endphp

{{-- Pilih bulan --}}
<nav class="panel month-nav" aria-label="Pilih bulan">
    <a href="{{ route('reports.index', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="icon-btn"
       aria-label="Bulan sebelumnya"><x-icon name="chevron-left" /></a>
    <h2 class="section-title">{{ $month->translatedFormat('F Y') }}</h2>
    <a href="{{ route('reports.index', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="icon-btn"
       aria-label="Bulan berikutnya"><x-icon name="chevron-right" /></a>
</nav>

<a href="{{ route('recap.show', $month->year) }}" class="panel list-item recap-link">
    <span class="cat-icon" aria-hidden="true"><x-icon name="calendar" /></span>
    <span class="list-body"><span class="list-title">Rekap {{ $month->year }}</span><span class="list-sub">Ringkasan keuanganmu setahun penuh</span></span>
    <x-icon name="chevron-right" size="18" />
</a>

<div class="print-only print-head">
    <strong>Sakuria · Laporan {{ $month->translatedFormat('F Y') }}</strong>
    <span>{{ auth()->user()->name }} · dicetak {{ now()->translatedFormat('j F Y H:i') }}</span>
</div>
<button type="button" class="btn btn-ghost btn-block no-print" style="margin-bottom: 12px" onclick="window.print()">
    <x-icon name="download" size="18" /> Cetak / simpan PDF
</button>

<div class="chips">
    <div class="chip">
        <div class="chip-label">Pemasukan</div>
        <span class="amount is-income">{{ $rp($monthIncome) }}</span>
        @if ($d = $delta($monthIncome, $prevIncome, false)) <span class="chip-delta {{ $d[1] }}">{{ $d[0] }}</span> @endif
    </div>
    <div class="chip">
        <div class="chip-label">Pengeluaran</div>
        <span class="amount is-expense">{{ $rp($monthExpense) }}</span>
        @if ($d = $delta($monthExpense, $prevExpense)) <span class="chip-delta {{ $d[1] }}">{{ $d[0] }}</span> @endif
    </div>
    <div class="chip">
        <div class="chip-label">Selisih</div>
        <span class="amount {{ $net < 0 ? 'is-expense' : '' }}">{{ $rp($net) }}</span>
    </div>
</div>

@if ($biggestRise)
    <div class="panel budget-alert is-warn" role="note" style="margin-bottom: 12px">
        <x-icon name="alert-circle" size="18" />
        <span>Pengeluaran <strong>{{ $biggestRise['name'] }}</strong> naik {{ $rp($biggestRise['total'] - $biggestRise['prev']) }}
            dibanding {{ $prevMonth->translatedFormat('F') }} ({{ $rp($biggestRise['prev']) }} → {{ $rp($biggestRise['total']) }}).</span>
    </div>
@endif

{{-- Pengeluaran per kategori: batang horizontal berurutan, satu warna --}}
<section class="panel chart-card" aria-labelledby="cat-title">
    <h2 class="section-title" id="cat-title">Pengeluaran per Kategori</h2>
    @if ($byCategory->isEmpty())
        <p class="hint">Belum ada pengeluaran di bulan ini.</p>
    @else
        <ul class="hbars">
            @foreach ($byCategory as $row)
                @php $share = $monthExpense > 0 ? round($row['total'] / $monthExpense * 100) : 0; @endphp
                <li title="{{ $row['name'] }}: {{ $rp($row['total']) }} ({{ $share }}%)">
                    <div class="hbar-meta">
                        <span><span aria-hidden="true"><x-cat-icon :icon="$row['icon']" :label="$row['name']" :size="16" /></span> {{ $row['name'] }}</span>
                        <span><span class="amount">{{ $rp($row['total']) }}</span> <span class="t-muted">· {{ $share }}%</span></span>
                    </div>
                    <div class="hbar-track" aria-hidden="true">
                        <span class="hbar-fill" style="width: {{ max(round($row['total'] / $maxCat * 100, 1), 1) }}%"></span>
                    </div>
                    @if ($d = $delta($row['total'], $row['prev'])) <span class="chip-delta {{ $d[1] }}">{{ $d[0] }}</span> @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>

{{-- Tren 6 bulan: grouped bar, 2 seri dengan legenda + tabel --}}
<section class="panel chart-card" aria-labelledby="trend-title">
    <h2 class="section-title" id="trend-title">Pemasukan & Pengeluaran, 6 Bulan</h2>
    <div class="legend" aria-hidden="true">
        <span><i class="swatch is-income"></i> Pemasukan</span>
        <span><i class="swatch is-expense"></i> Pengeluaran</span>
    </div>
    <div class="chart-box">
        <canvas id="trend-chart" role="img"
                aria-label="Grafik batang pemasukan dan pengeluaran 6 bulan terakhir. Rinciannya ada di tabel di bawah."></canvas>
    </div>
    <details class="chart-table">
        <summary>Lihat tabel</summary>
        <table>
            <thead><tr><th scope="col">Bulan</th><th scope="col">Pemasukan</th><th scope="col">Pengeluaran</th></tr></thead>
            <tbody>
                @foreach ($trend as $t)
                    <tr><th scope="row">{{ $t['label'] }}</th><td class="amount">{{ $rp($t['income']) }}</td><td class="amount">{{ $rp($t['expense']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </details>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    (function () {
        if (!window.Chart) return; // offline: tabel tetap tersedia
        var css = getComputedStyle(document.documentElement);
        var v = function (name) { return css.getPropertyValue(name).trim(); };
        var trend = @json($trend);
        // Saat nominal disembunyikan (tombol mata), sumbu dan tooltip ikut disamarkan
        var hidden = function () { return document.documentElement.dataset.moneyHidden === '1'; };
        var rp = function (n) { return hidden() ? 'Rp ******' : 'Rp ' + Math.round(n).toLocaleString('id-ID'); };
        var short = function (n) {
            if (hidden()) return '•••';
            if (n >= 1e9) return (n / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' M';
            if (n >= 1e6) return (n / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt';
            if (n >= 1e3) return (n / 1e3).toLocaleString('id-ID', { maximumFractionDigits: 0 }) + ' rb';
            return n;
        };
        var bar = { borderRadius: { topLeft: 4, topRight: 4 }, borderSkipped: 'bottom', barPercentage: 0.9, categoryPercentage: 0.7 };

        var chart = new Chart(document.getElementById('trend-chart'), {
            type: 'bar',
            data: {
                labels: trend.map(function (t) { return t.label; }),
                datasets: [
                    Object.assign({ label: 'Pemasukan', data: trend.map(function (t) { return t.income; }), backgroundColor: v('--chart-income') }, bar),
                    Object.assign({ label: 'Pengeluaran', data: trend.map(function (t) { return t.expense; }), backgroundColor: v('--chart-expense') }, bar)
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 300 },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false }, // legenda HTML di atas grafik
                    tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + rp(c.parsed.y); } } }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { color: v('--muted') }, border: { color: v('--border') } },
                    y: { beginAtZero: true, grid: { color: v('--border') }, border: { display: false },
                         ticks: { color: v('--muted'), maxTicksLimit: 5, callback: short } }
                }
            }
        });
        document.addEventListener('money-visibility', function () { chart.update(); });
    })();
</script>
@endsection
