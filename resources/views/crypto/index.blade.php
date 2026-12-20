@extends('layouts.app')

@section('title', 'Aset Crypto')
@section('back', route('accounts.index'))

@section('content')
@php
    $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
    $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 8, ',', '.'), '0'), ',');
    $sym = fn ($coin) => \App\Models\CryptoHolding::COINS[$coin][0] ?? strtoupper($coin);
@endphp

@if ($holdings->isEmpty() && $wallets->isEmpty())
    <p class="page-sub" style="margin-bottom: 12px">Catat koin yang kamu punya, atau pantau wallet Solana-mu. Nilainya dalam Rupiah diperbarui otomatis dari harga pasar.</p>
@else
    <section class="panel summary" aria-label="Total nilai crypto">
        <div class="summary-label">Total Nilai Crypto</div>
        <div class="summary-value">{{ $rp($total) }}</div>
        <p class="list-sub">
            @if ($prices['at'])
                Harga dari CoinGecko, diperbarui {{ \Illuminate\Support\Carbon::createFromTimestamp($prices['at'])->diffForHumans() }}.
            @else
                Harga pasar belum bisa diambil. Coba lagi beberapa saat lagi.
            @endif
        </p>
    </section>
@endif

{{-- Harga pasar koin yang dipegang; ketuk untuk chart lengkap --}}
@if ($chartCoins->isNotEmpty())
    @php
        // Garis mini 7 hari (SVG dari server, tanpa JS)
        $spark = function (array $v) {
            if (count($v) < 2) return null;
            $min = min($v); $span = (max($v) - $min) ?: 1; $n = count($v) - 1;
            return collect($v)->map(fn ($p, $i) => ($i ? 'L' : 'M') . round($i / $n * 100, 2) . ' ' . round(30 - ($p - $min) / $span * 28, 2))->join('');
        };
    @endphp
    <div class="section-head"><h2 class="section-title">Harga Pasar</h2><span class="list-sub">7 hari</span></div>
    <ul class="panel list" aria-label="Harga pasar koin yang kamu punya">
        @foreach ($chartCoins as $coin)
            @php
                $m = $markets[$coin] ?? null;
                $p = $m['price'] ?? $prices['idr'][$coin] ?? null;
                $chg = $m['change'] ?? null;
                $path = $spark($m['spark'] ?? []);
                $up = $chg === null || $chg >= 0;
            @endphp
            <li>
                <a href="{{ route('crypto.coin', $coin) }}" class="list-item market-row"
                   aria-label="{{ \App\Models\CryptoHolding::COINS[$coin][1] }}, {{ $p === null ? 'harga belum ada' : 'Rp ' . number_format($p, $p < 1000 ? 2 : 0, ',', '.') }}{{ $chg === null ? '' : ', ' . ($up ? 'naik ' : 'turun ') . number_format(abs($chg), 2, ',', '.') . ' persen dalam 7 hari' }}. Ketuk untuk chart">
                    <x-coin-logo :coin="$coin" />
                    <span class="list-body">
                        <span class="list-title">{{ $sym($coin) }}</span>
                        <span class="list-sub">{{ \App\Models\CryptoHolding::COINS[$coin][1] }}</span>
                    </span>
                    @if ($path)
                        <svg class="spark {{ $up ? 'is-up' : 'is-down' }}" viewBox="0 0 100 32" preserveAspectRatio="none" aria-hidden="true"><path d="{{ $path }}" vector-effect="non-scaling-stroke"/></svg>
                    @endif
                    <span class="list-body market-price">
                        <span class="amount">{{ $p === null ? '–' : 'Rp ' . number_format($p, $p < 1000 ? 2 : 0, ',', '.') }}</span>
                        @if ($chg !== null)
                            <span class="list-sub amount {{ $up ? 'is-income' : 'is-expense' }}">{{ $up ? '+' : '−' }}{{ number_format(abs($chg), 2, ',', '.') }}%</span>
                        @endif
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
    <p class="hint" style="margin-top: 6px">Harga dari CoinGecko. Ketuk koin untuk melihat chart lengkap.</p>
@endif

{{-- Wallet Solana: saldo dibaca dari blockchain --}}
<div class="section-head"><h2 class="section-title">Wallet Solana</h2></div>
@if ($wallets->isNotEmpty())
    <ul class="panel list" aria-label="Daftar wallet Solana">
        @foreach ($wallets as $w)
            @php $bal = $w->balances(); $value = $w->value($prices); @endphp
            <li>
                <div class="list-item">
                    <span class="cat-icon" aria-hidden="true"><x-icon name="wallet" /></span>
                    <span class="list-body">
                        <span class="list-title">{{ $w->label ?: $w->shortAddress() }}</span>
                        <span class="list-sub">
                            @if ($bal['at'] === null)
                                Saldo belum bisa dibaca dari jaringan Solana
                            @elseif (empty($bal['coins']))
                                Kosong · {{ $w->shortAddress() }}
                            @else
                                {{ collect($bal['coins'])->map(fn ($q, $c) => $qty($q) . ' ' . $sym($c))->join(' · ') }}
                            @endif
                        </span>
                    </span>
                    <span class="amount">{{ $value === null ? '–' : $rp($value) }}</span>
                    <form action="{{ route('wallets.destroy', $w) }}" method="POST" style="margin:0"
                          onsubmit="return confirm('Hapus wallet ini dari Sakuria? Isi wallet-mu tidak terpengaruh.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="icon-btn is-danger" aria-label="Hapus wallet {{ $w->label ?: $w->shortAddress() }}">
                            <x-icon name="trash" size="18" />
                        </button>
                    </form>
                </div>
            </li>
        @endforeach
    </ul>
@endif

<form action="{{ route('wallets.store') }}" method="POST" class="panel form-card" style="margin-top: 10px">
    @csrf
    <div class="field">
        <label class="label" for="address">Alamat wallet Solana</label>
        <input class="input @error('address') is-invalid @enderror" type="text" name="address" id="address"
               maxlength="64" autocomplete="off" autocapitalize="off" spellcheck="false" required
               placeholder="Tempel alamat publik" value="{{ old('address') }}"
               aria-describedby="address-hint @error('address') address-error @enderror" @error('address') aria-invalid="true" @enderror>
        <div class="hint" id="address-hint">Hanya alamat publik. Sakuria tidak pernah meminta seed phrase atau private key, jangan pernah memasukkannya di mana pun.</div>
        @error('address') <div class="error-text" id="address-error">{{ $message }}</div> @enderror
    </div>
    <div class="field">
        <label class="label" for="label">Nama <span class="label-opt">(opsional)</span></label>
        <input class="input @error('label') is-invalid @enderror" type="text" name="label" id="label" maxlength="50"
               placeholder="Contoh: Phantom utama" value="{{ old('label') }}">
        @error('label') <div class="error-text">{{ $message }}</div> @enderror
    </div>
    <button type="submit" class="btn btn-block"><x-icon name="plus" size="18" /> Pantau Wallet</button>
</form>

{{-- Catatan manual --}}
<div class="section-head"><h2 class="section-title">Catatan Manual</h2></div>
@if ($holdings->isEmpty())
    <section class="panel">
        <div class="empty">
            <span class="empty-icon"><x-icon name="trending-up" size="26" /></span>
            <strong>Belum ada catatan crypto</strong>
            <span>Untuk koin di exchange atau jaringan lain, misalnya 0,005 BTC.</span>
        </div>
    </section>
@else
    <ul class="panel list" aria-label="Daftar aset crypto">
        @foreach ($holdings as $h)
            @php $value = $h->value($prices); $profit = $h->profit($prices); @endphp
            <li>
                <a href="{{ route('crypto.edit', $h) }}" class="list-item">
                    <span class="cat-icon" aria-hidden="true"><x-icon name="trending-up" /></span>
                    <span class="list-body">
                        <span class="list-title">{{ $h->coinName() }}</span>
                        <span class="list-sub">{{ $qty($h->quantity) }} {{ $h->symbol() }}@if ($h->note) · {{ $h->note }}@endif</span>
                    </span>
                    <span class="list-body" style="text-align: right; flex: 0 0 auto">
                        <span class="amount">{{ $value === null ? 'Harga belum ada' : $rp($value) }}</span>
                        @if ($profit !== null)
                            <span class="list-sub amount {{ $profit >= 0 ? 'is-income' : 'is-expense' }}">
                                {{ $profit >= 0 ? '+' : '' }}{{ $rp($profit) }}
                                @if ((float) $h->cost_basis > 0) ({{ number_format($profit / (float) $h->cost_basis * 100, 1, ',', '.') }}%) @endif
                            </span>
                        @endif
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
@endif

<a href="{{ route('crypto.create') }}" class="btn btn-block" style="margin-top: 16px"><x-icon name="plus" size="18" /> Tambah Catatan Crypto</a>
@endsection
