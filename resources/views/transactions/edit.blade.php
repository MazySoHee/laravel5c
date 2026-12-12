@extends('layouts.app')

@section('title', 'Ubah Transaksi')
@section('sheet', true)

@section('content')
<div class="sheet">
    <form action="{{ route('transactions.update', $transaction) }}" method="POST" enctype="multipart/form-data" class="sheet-form">
        @csrf
        @method('PUT')
        @include('transactions._form', ['submitLabel' => 'Perbarui Transaksi', 'closeUrl' => route('transactions.index')])
        <p class="hint" style="text-align: center">Saldo akun disesuaikan otomatis setelah disimpan.</p>
    </form>

    <form action="{{ route('transactions.destroy', $transaction) }}" method="POST" class="danger-zone"
          onsubmit="return confirm('Hapus transaksi ini? Saldo akun akan disesuaikan kembali.')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger btn-block"><x-icon name="trash" size="18" /> Hapus Transaksi</button>
    </form>
</div>
@endsection
