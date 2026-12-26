@extends('layouts.app')

@section('title', 'Kalender Keuangan')
@section('back', route('dashboard'))

@section('content')
@php
    $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.');
    $short = fn ($n) => $n >= 1000000 ? rtrim(rtrim(number_format($n / 1000000, 1, ',', ''), '0'), ',') . 'jt' : ($n >= 1000 ? floor($n / 1000) . 'rb' : (int) $n);
    $first = $month->copy()->startOfMonth();
    $blank = $first->dayOfWeekIso - 1; // Senin = kolom pertama
@endphp

<nav class="panel month-nav" aria-label="Pilih bulan">
    <a href="{{ route('calendar.index', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="icon-btn" aria-label="Bulan sebelumnya"><x-icon name="chevron-left" /></a>
    <h2 class="section-title">{{ $month->translatedFormat('F Y') }}</h2>
    <a href="{{ route('calendar.index', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="icon-btn" aria-label="Bulan berikutnya"><x-icon name="chevron-right" /></a>
</nav>

<section class="panel cal" aria-label="Kalender {{ $month->translatedFormat('F Y') }}">
    <div class="cal-grid cal-head" aria-hidden="true">
        @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $wd)
            <span>{{ $wd }}</span>
        @endforeach
    </div>
    <div class="cal-grid">
        @for ($i = 0; $i < $blank; $i++)
            <span aria-hidden="true"></span>
        @endfor
        @for ($d = $first->copy(); $d->isSameMonth($month); $d->addDay())
            @php
                $info = $days[$d->toDateString()] ?? [];
                $label = $d->translatedFormat('j F') . collect([
                    isset($info['income']) ? 'masuk ' . $rp($info['income']) : null,
                    isset($info['expense']) ? 'keluar ' . $rp($info['expense']) : null,
                    isset($info['scheduled']) ? 'ada jadwal' : null,
                ])->filter()->map(fn ($t) => ', ' . $t)->join('');
            @endphp
            <a href="{{ route('calendar.index', ['month' => $month->format('Y-m'), 'date' => $d->toDateString()]) }}"
               class="cal-day {{ $d->isToday() ? 'is-today' : '' }} {{ $d->isSameDay($selected) ? 'is-selected' : '' }}"
               aria-label="{{ $label }}" @if ($d->isSameDay($selected)) aria-current="date" @endif>
                <span class="cal-num">{{ $d->day }}</span>
                @isset($info['expense']) <span class="cal-amt is-expense" data-mask="•••">-{{ $short($info['expense']) }}</span> @endisset
                @isset($info['income']) <span class="cal-amt is-income" data-mask="•••">+{{ $short($info['income']) }}</span> @endisset
                @isset($info['scheduled']) <span class="cal-dot" aria-hidden="true"></span> @endisset
            </a>
        @endfor
    </div>
    <p class="cal-legend"><span class="cal-dot" aria-hidden="true"></span> ada tagihan, transaksi berulang, atau utang jatuh tempo</p>
</section>

<div class="section-head">
    <h2 class="section-title">{{ $selected->isToday() ? 'Hari ini' : $selected->translatedFormat('l, j F') }}</h2>
    <a href="{{ route('transactions.create') }}" class="link">+ Transaksi</a>
</div>
@if ($dayTransactions->isEmpty() && $daySchedule->isEmpty())
    <section class="panel"><div class="empty"><span class="empty-icon"><x-icon name="calendar" size="26" /></span><span>Tidak ada transaksi atau jadwal di tanggal ini.</span></div></section>
@else
    <ul class="panel list" aria-label="Transaksi dan jadwal tanggal terpilih">
        @foreach ($daySchedule as $e)
            <li>
                <a href="{{ $e['url'] }}" class="list-item">
                    <span class="cat-icon {{ $e['type'] === 'income' ? 'income' : 'expense' }}" aria-hidden="true"><x-icon :name="$e['icon']" /></span>
                    <span class="list-body"><span class="list-title">{{ $e['title'] }}</span><span class="list-sub">{{ $e['sub'] }} · terjadwal</span></span>
                    <span class="amount money {{ $e['type'] === 'income' ? 'is-income' : 'is-expense' }}">{{ $e['type'] === 'income' ? '+' : '-' }}{{ $rp($e['amount']) }}</span>
                </a>
            </li>
        @endforeach
        @foreach ($dayTransactions as $t)
            <li>
                <a href="{{ route('transactions.edit', $t) }}" class="list-item">
                    <span class="cat-icon {{ $t->type === 'income' ? 'income' : '' }}" aria-hidden="true"><x-cat-icon :icon="$t->category?->icon" :label="$t->category?->name" /></span>
                    <span class="list-body"><span class="list-title">{{ $t->description ?: $t->category?->name }}</span><span class="list-sub">{{ $t->category?->name }} · {{ $t->account?->name }}</span></span>
                    <span class="amount money {{ $t->type === 'income' ? 'is-income' : 'is-expense' }}">{{ $t->type === 'income' ? '+' : '-' }}{{ $rp($t->amount) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif

@php $upcoming = $schedule->filter(fn ($e) => $e['date']->gte(today()))->values(); @endphp
@if ($upcoming->isNotEmpty())
    <div class="section-head">
        <h2 class="section-title">Akan datang bulan ini</h2>
        <span class="list-sub">keluar <span class="money">{{ $rp($upcomingTotal) }}</span></span>
    </div>
    <ul class="panel list" aria-label="Jadwal yang akan datang">
        @foreach ($upcoming as $e)
            <li>
                <a href="{{ route('calendar.index', ['month' => $month->format('Y-m'), 'date' => $e['date']->toDateString()]) }}" class="list-item">
                    <span class="cal-date" aria-hidden="true"><strong>{{ $e['date']->day }}</strong>{{ $e['date']->translatedFormat('M') }}</span>
                    <span class="list-body"><span class="list-title">{{ $e['title'] }}</span><span class="list-sub">{{ $e['sub'] }} · {{ $e['date']->translatedFormat('l, j F') }}</span></span>
                    <span class="amount money {{ $e['type'] === 'income' ? 'is-income' : 'is-expense' }}">{{ $e['type'] === 'income' ? '+' : '-' }}{{ $rp($e['amount']) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif

<a href="{{ route('calendar.export') }}" class="btn btn-ghost btn-block" style="margin-top: 16px" download>
    <x-icon name="download" size="18" /> Simpan jadwal ke kalender HP (.ics)
</a>
<p class="hint">Berisi tagihan, cicilan, dan utang 12 bulan ke depan, dengan pengingat sehari sebelumnya. Buka berkasnya di HP untuk menambahkan ke Google Calendar atau Kalender iPhone.</p>
@endsection
