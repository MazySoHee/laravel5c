@extends('layouts.app')

@section('title', 'Beranda · Sakuria')

@section('content')
@php
    $netMonth = $monthlyIncome - $monthlyExpense;
    $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
@endphp

{{-- Kepala biru: saldo + aksi cepat, lalu kartu menu yang menumpuk di bawahnya --}}
<section class="hero" aria-label="Ringkasan saldo">
    <div class="hero-top">
        <div class="home-hello">Halo, {{ auth()->user()->name }}</div>
        <div class="head-actions">
            <a href="{{ route('search') }}" class="hero-btn" aria-label="Cari"><x-icon name="search" size="20" /></a>
            <button type="button" class="hero-btn" id="money-toggle" aria-label="Sembunyikan saldo" aria-pressed="false">
                <x-icon name="eye" size="20" data-eye="show" />
                <x-icon name="eye-off" size="20" data-eye="hide" hidden />
            </button>
            <a href="{{ route('profile') }}" class="hero-btn" aria-label="Profil"><x-icon name="user" size="20" /></a>
        </div>
    </div>
    <div class="hero-label">Total Saldo</div>
    <div class="hero-value money">{{ $rp($totalBalance) }}</div>
    <div class="hero-month">
        <span>Masuk <strong class="money">{{ $rp($monthlyIncome) }}</strong></span>
        <span>Keluar <strong class="money">{{ $rp($monthlyExpense) }}</strong></span>
        <span class="sr-only">Selisih {{ $rp($netMonth) }}</span>
    </div>

    <nav class="hero-actions" aria-label="Aksi cepat">
        @foreach ([
            [route('transactions.create', ['type' => 'income']), 'arrow-up-circle', 'Pemasukan'],
            [route('transactions.create', ['type' => 'expense']), 'arrow-down-circle', 'Pengeluaran'],
            [route('transfers.create'), 'repeat', 'Transfer'],
            [route('user-transfers.create'), 'arrow-left-right', 'Kirim'],
        ] as [$url, $icon, $label])
            <a href="{{ $url }}" class="hero-action">
                <span class="hero-action-icon" aria-hidden="true"><x-icon :name="$icon" size="24" /></span>
                {{ $label }}
            </a>
        @endforeach
    </nav>
</section>

<form action="{{ route('transactions.quick') }}" method="POST" class="panel quick-add">
    @csrf
    <label class="label" for="quick">Catat cepat</label>
    <div class="quick-row">
        <input class="input @error('quick') is-invalid @enderror" type="text" name="quick" id="quick" maxlength="200"
               value="{{ old('quick') }}" placeholder="kopi 25rb · +gaji 5jt" autocomplete="off" enterkeyhint="send"
               aria-describedby="quick-hint @error('quick') quick-error @enderror" @error('quick') aria-invalid="true" @enderror>
        <button type="submit" class="btn" aria-label="Simpan catatan cepat"><x-icon name="check" size="20" /></button>
    </div>
    @error('quick') <div class="error-text" id="quick-error">{{ $message }}</div> @enderror
    <p class="hint" id="quick-hint">Kategori dan akun ditebak dari transaksi serupa. Awali dengan + untuk pemasukan.</p>
</form>

@foreach ($priceAlerts as $alert)
    <div class="alert alert-warn price-hit" role="status">
        <x-icon name="bell" size="20" />
        <span><a href="{{ route('crypto.coin', $alert->coin) }}">{{ $alert->label() }}</a> sudah tercapai, {{ $alert->triggered_at->diffForHumans() }}.</span>
        <form action="{{ route('price-alerts.destroy', $alert) }}" method="POST">
            @csrf
            @method('DELETE')
            <button type="submit" class="icon-btn" aria-label="Tutup peringatan {{ $alert->label() }}"><x-icon name="x" size="18" /></button>
        </form>
    </div>
@endforeach

@if ($favorites->isNotEmpty())
    {{-- Di luar form catat cepat: form tidak boleh bersarang --}}
    <div class="favorite-row" aria-label="Transaksi favorit">
        @foreach ($favorites as $fav)
            <form action="{{ route('favorites.use', $fav) }}" method="POST">
                @csrf
                <button type="submit" class="choice favorite-chip" aria-label="Catat {{ $fav->label() }} {{ $rp($fav->amount) }} hari ini">
                    <x-cat-icon :icon="$fav->category->icon" :label="$fav->category->name" :size="16" />
                    {{ $fav->label() }} <small class="money">{{ $rp($fav->amount) }}</small>
                </button>
            </form>
        @endforeach
        <a href="{{ route('favorites.index') }}" class="choice choice-new" aria-label="Atur favorit"><x-icon name="pencil" size="16" /></a>
    </div>
@endif

<nav class="panel menu-grid" aria-label="Menu">
    @foreach ([
        [route('accounts.index'), 'wallet', 'Akun', 'blue'],
        [route('crypto.index'), 'trending-up', 'Crypto', 'orange'],
        [route('budgets.index'), 'target', 'Anggaran', 'green'],
        [route('reports.index'), 'bar-chart', 'Laporan', 'blue'],
        [route('goals.index'), 'landmark', 'Tabungan', 'green'],
        [route('subscriptions.index'), 'repeat', 'Langganan', 'orange'],
        [route('recurring.index'), 'list', 'Berulang', 'blue'],
        [route('calendar.index'), 'calendar', 'Kalender', 'green'],
    ] as [$url, $icon, $label, $tone])
        <a href="{{ $url }}" class="menu-item">
            <span class="menu-icon is-{{ $tone }}" aria-hidden="true"><x-icon :name="$icon" size="24" /></span>
            {{ $label }}
        </a>
    @endforeach
</nav>

@php
    $user = auth()->user();
    $steps = [
        ['done' => $totalAccounts > 0, 'title' => 'Tambah kartu pertama', 'sub' => 'Uang tunai, rekening bank, atau e-wallet beserta saldonya', 'url' => route('accounts.create')],
        ['done' => $totalTransactions > 0, 'title' => 'Catat transaksi pertama', 'sub' => 'Misalnya makan siang hari ini', 'url' => route('transactions.create')],
        ['done' => $user->hasVerifiedEmail(), 'title' => $user->email ? 'Verifikasi email' : 'Tambahkan email', 'sub' => 'Supaya PIN bisa dipulihkan jika lupa', 'url' => route('profile')],
    ];
    // Panduan tampil sampai kartu & transaksi pertama ada
    $onboarding = ! ($steps[0]['done'] && $steps[1]['done']);
@endphp

@if ($onboarding)
    <section class="panel onboarding" aria-labelledby="onboarding-title">
        <h2 id="onboarding-title" class="section-title">Mulai pakai Sakuria</h2>
        <p class="list-sub">{{ collect($steps)->where('done', true)->count() }} dari {{ count($steps) }} langkah selesai</p>
        <ol class="list">
            @foreach ($steps as $i => $step)
                <li>
                    <a href="{{ $step['url'] }}" class="list-item {{ $step['done'] ? 'is-done' : '' }}">
                        <span class="cat-icon {{ $step['done'] ? 'income' : '' }}" aria-hidden="true">
                            @if ($step['done']) <x-icon name="check" size="18" /> @else {{ $i + 1 }} @endif
                        </span>
                        <span class="list-body">
                            <span class="list-title">{{ $step['title'] }}@if ($step['done'])<span class="sr-only"> (selesai)</span>@endif</span>
                            <span class="list-sub">{{ $step['sub'] }}</span>
                        </span>
                        <x-icon name="chevron-right" size="18" />
                    </a>
                </li>
            @endforeach
        </ol>
        <p class="list-sub" style="padding: 10px 0 12px"><a href="{{ route('guide') }}">Kenali semua fitur Sakuria</a></p>
    </section>
@endif


@unless ($onboarding || auth()->user()->hasVerifiedEmail())
    <a href="{{ route('profile') }}" class="panel budget-alert is-warn">
        <x-icon name="alert-circle" size="20" />
        <span class="list-body">
            <span class="list-title">{{ auth()->user()->email ? 'Verifikasi emailmu' : 'Tambahkan email' }}</span>
            <span class="list-sub">Supaya PIN bisa dipulihkan jika kamu lupa</span>
        </span>
        <x-icon name="chevron-right" size="18" />
    </a>
@endunless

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

@if ($upcomingSubs->isNotEmpty())
    <a href="{{ route('subscriptions.index') }}" class="panel budget-alert is-warn">
        <x-icon name="repeat" size="20" />
        <span class="list-body">
            <span class="list-title">{{ $upcomingSubs->count() }} langganan ditagih minggu ini</span>
            <span class="list-sub">{{ $upcomingSubs->pluck('name')->join(', ') }} · total <span class="money">{{ $rp($upcomingSubs->sum('amount')) }}</span></span>
        </span>
        <x-icon name="chevron-right" size="18" />
    </a>
@endif

@if ($cryptoValue !== null)
    <a href="{{ route('crypto.index') }}" class="panel budget-alert">
        <x-icon name="trending-up" size="20" />
        <span class="list-body">
            <span class="list-title">Aset Crypto</span>
            <span class="list-sub">Tidak termasuk Total Saldo</span>
        </span>
        <span class="amount money">{{ $rp($cryptoValue) }}</span>
        <x-icon name="chevron-right" size="18" />
    </a>
@endif

@if ($insights || $projection)
    <div class="section-head">
        <h2 class="section-title">Wawasan Bulan Ini</h2>
        <a href="{{ route('reports.index') }}" class="link">Laporan</a>
    </div>
@endif

@if ($projection)
    @php $short = $projection['end'] < 0; @endphp
    <section class="panel projection {{ $short ? 'is-over' : '' }}" aria-labelledby="projection-title">
        <div class="projection-head">
            <span class="cat-icon {{ $short ? 'expense' : 'income' }}" aria-hidden="true"><x-icon :name="$short ? 'alert-circle' : 'target'" /></span>
            <span class="list-body">
                <span class="list-title" id="projection-title">Perkiraan saldo {{ now()->endOfMonth()->translatedFormat('j F') }}</span>
                <span class="list-sub">{{ $short ? 'Saldo diperkirakan tidak cukup sampai akhir bulan' : 'Bila kebiasaan belanja tetap sama' }}</span>
            </span>
            <span class="amount money {{ $short ? 'is-expense' : '' }}">{{ $rp($projection['end']) }}</span>
        </div>
        <dl class="projection-rows">
            <div><dt>Saldo sekarang</dt><dd class="amount money">{{ $rp($projection['balance']) }}</dd></div>
            @if ($projection['income'] > 0)
                <div><dt>Pemasukan terjadwal</dt><dd class="amount money is-income">+{{ $rp($projection['income']) }}</dd></div>
            @endif
            @if ($projection['bills'] > 0)
                <div><dt>Tagihan & transaksi berulang</dt><dd class="amount money is-expense">-{{ $rp($projection['bills']) }}</dd></div>
            @endif
            @if ($projection['days'] > 0)
                <div><dt>Belanja harian ({{ $projection['days'] }} hari × <span class="money">{{ $rp($projection['perDay']) }}</span>)</dt><dd class="amount money is-expense">-{{ $rp($projection['daily']) }}</dd></div>
            @endif
        </dl>
    </section>
@endif

@if ($insights)
    <ul class="panel list" aria-label="Wawasan pengeluaran bulan ini" style="margin-top: 10px">
        @foreach ($insights as $tip)
            <li class="list-item">
                <span class="cat-icon {{ $tip['tone'] }}" aria-hidden="true"><x-icon :name="$tip['icon']" /></span>
                <span class="list-body">
                    <span class="list-title">{{ $tip['title'] }}</span>
                    <span class="list-sub">{{ $tip['sub'] }}</span>
                </span>
                <span class="amount money">{{ $rp($tip['amount']) }}</span>
            </li>
        @endforeach
    </ul>
@endif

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
            // Nominal asli disimpan di data-real, diganti bintang saat disembunyikan
            root.querySelectorAll('.money').forEach(function (el) {
                if (el.dataset.real === undefined) el.dataset.real = el.textContent;
                el.textContent = hidden ? 'Rp ******' : el.dataset.real;
            });
            // SVG tidak punya properti .hidden, jadi pakai atribut
            btn.querySelector('[data-eye="show"]').toggleAttribute('hidden', hidden);
            btn.querySelector('[data-eye="hide"]').toggleAttribute('hidden', !hidden);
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
