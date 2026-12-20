@extends('layouts.app')

@section('title', 'Riwayat Transaksi')

@section('content')
@php
    $net = $totalIncome - $totalExpense;
    $activeFilters = collect(request()->only(['q', 'month', 'type', 'account_id', 'category_id']))->filter()->count();
@endphp

@include('transactions._tabs')

{{-- Ringkasan (mengikuti filter yang aktif) --}}
<section class="chips" aria-label="Ringkasan sesuai filter">
    <div class="chip">
        <div class="chip-label">Masuk</div>
        <span class="amount is-income">Rp {{ number_format($totalIncome, 0, ',', '.') }}</span>
    </div>
    <div class="chip">
        <div class="chip-label">Keluar</div>
        <span class="amount is-expense">Rp {{ number_format($totalExpense, 0, ',', '.') }}</span>
    </div>
    <div class="chip">
        <div class="chip-label">Selisih</div>
        <span class="amount {{ $net < 0 ? 'is-expense' : '' }}">{{ $net < 0 ? '-' : '' }}Rp {{ number_format(abs($net), 0, ',', '.') }}</span>
    </div>
</section>

{{-- Filter (bisa dilipat) --}}
<details class="panel filters" @if ($activeFilters) open @endif>
    <summary>
        <x-icon name="filter" size="18" /> Filter
        @if ($activeFilters) <span class="filters-count">{{ $activeFilters }} aktif</span> @endif
    </summary>
    <form method="GET" action="{{ route('transactions.index') }}" class="filters-body">
        <div class="field">
            <label class="label" for="f-q">Cari keterangan</label>
            <input class="input" type="search" id="f-q" name="q" maxlength="100" value="{{ request('q') }}" placeholder="Contoh: kopi, bensin">
        </div>
        <div class="form-row">
            <div class="field">
                <label class="label" for="f-month">Bulan</label>
                <input class="input" type="month" id="f-month" name="month" value="{{ request('month') }}">
            </div>
            <div class="field">
                <label class="label" for="f-type">Tipe</label>
                <select class="input" id="f-type" name="type">
                    <option value="">Semua</option>
                    <option value="income" @selected(request('type') === 'income')>Pemasukan</option>
                    <option value="expense" @selected(request('type') === 'expense')>Pengeluaran</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="field">
                <label class="label" for="f-account">Akun</label>
                <select class="input" id="f-account" name="account_id">
                    <option value="">Semua</option>
                    @foreach ($accounts as $account)
                        <option value="{{ $account->id }}" @selected((string) request('account_id') === (string) $account->id)>{{ $account->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label class="label" for="f-category">Kategori</label>
                <select class="input" id="f-category" name="category_id">
                    <option value="">Semua</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) request('category_id') === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn">Terapkan</button>
            <a href="{{ route('transactions.index') }}" class="btn btn-ghost">Reset</a>
        </div>
        <a href="{{ route('transactions.export', request()->query()) }}" class="btn btn-ghost btn-block" download>
            <x-icon name="list" size="18" /> Unduh CSV (sesuai filter)
        </a>
        <a href="{{ route('transactions.import') }}" class="btn btn-ghost btn-block" style="margin-top: 8px">
            <x-icon name="download" size="18" /> Impor CSV
        </a>
    </form>
</details>

{{-- Daftar, dikelompokkan per tanggal --}}
<section class="panel" aria-label="Daftar transaksi">
    @if ($transactions->isEmpty())
        <div class="empty">
            <span class="empty-icon"><x-icon name="inbox" size="26" /></span>
            <strong>Belum ada transaksi</strong>
            <span>Coba ubah filter, atau ketuk tombol + untuk mencatat transaksi.</span>
        </div>
    @else
        <ul class="list">
            @foreach ($transactions->groupBy(fn ($t) => $t->transaction_date->toDateString()) as $date => $items)
                <li>
                    <h3 class="list-date">{{ \Illuminate\Support\Carbon::parse($date)->translatedFormat('l, d F Y') }}</h3>
                    <ul class="list">
                        @foreach ($items as $trx)
                            <li>@include('transactions._item', ['trx' => $trx])</li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    @endif
</section>

{{ $transactions->links('transactions.pagination') }}
@endsection
