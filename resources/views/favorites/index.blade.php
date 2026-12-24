@extends('layouts.app')

@section('title', 'Transaksi Favorit')
@section('back', route('dashboard'))

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.'); @endphp
<p class="page-sub" style="margin-bottom: 12px">Transaksi yang sering diulang, seperti parkir atau bensin. Ketuk di Beranda untuk mencatatnya hari ini.</p>

@if ($favorites->isEmpty())
    <section class="panel">
        <div class="empty">
            <span class="empty-icon"><x-icon name="heart" size="26" /></span>
            <strong>Belum ada favorit</strong>
            <span>Saat menambah transaksi, centang "Simpan sebagai favorit".</span>
            <a href="{{ route('transactions.create') }}" class="btn">Tambah Transaksi</a>
        </div>
    </section>
@else
    <ul class="panel list" aria-label="Daftar transaksi favorit">
        @foreach ($favorites as $fav)
            <li class="list-item">
                <span class="cat-icon {{ $fav->type === 'income' ? 'income' : '' }}" aria-hidden="true"><x-cat-icon :icon="$fav->category->icon" :label="$fav->category->name" /></span>
                <span class="list-body">
                    <span class="list-title">{{ $fav->label() }}</span>
                    <span class="list-sub">{{ $fav->category->name }} · {{ $fav->account->name }}</span>
                </span>
                <span class="amount {{ $fav->type === 'income' ? 'is-income' : 'is-expense' }}">{{ $fav->type === 'income' ? '+' : '-' }}{{ $rp($fav->amount) }}</span>
                <form action="{{ route('favorites.destroy', $fav) }}" method="POST" onsubmit="return confirm('Hapus favorit ini? Transaksi yang sudah tercatat tidak ikut terhapus.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="icon-btn is-danger" aria-label="Hapus favorit {{ $fav->label() }}"><x-icon name="trash" size="18" /></button>
                </form>
            </li>
        @endforeach
    </ul>
    <p class="hint">Maksimal {{ \App\Models\TransactionTemplate::MAX }} favorit. Untuk menambah, centang "Simpan sebagai favorit" saat menambah transaksi.</p>
@endif
@endsection
