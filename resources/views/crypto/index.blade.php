@extends('layouts.app')

@section('title', 'Aset Crypto')
@section('back', route('accounts.index'))

@section('content')
@php
    $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
    $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 8, ',', '.'), '0'), ',');
@endphp

@if ($holdings->isEmpty())
    <p class="page-sub" style="margin-bottom: 12px">Catat koin yang kamu punya. Nilainya dalam Rupiah diperbarui otomatis dari harga pasar.</p>
    <section class="panel">
        <div class="empty">
            <span class="empty-icon"><x-icon name="trending-up" size="26" /></span>
            <strong>Belum ada aset crypto</strong>
            <span>Tambahkan koin pertamamu, misalnya 0,005 BTC.</span>
        </div>
    </section>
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

    <ul class="panel list" aria-label="Daftar aset crypto" style="margin-top: 14px">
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

<a href="{{ route('crypto.create') }}" class="btn btn-block" style="margin-top: 16px"><x-icon name="plus" size="18" /> Tambah Aset Crypto</a>
@endsection
