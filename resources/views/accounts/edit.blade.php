@extends('layouts.app')

@section('title', 'Ubah Akun')
@section('back', route('accounts.show', $account))

@section('content')
<form action="{{ route('accounts.update', $account) }}" method="POST" class="panel form-card">
    @csrf
    @method('PUT')
    @include('accounts._form', [
        'submitLabel'  => 'Perbarui Akun',
        'balanceLabel' => 'Saldo',
        'balanceHint'  => 'Mengubah saldo di sini tidak tercatat sebagai transaksi. Untuk koreksi yang tercatat, gunakan menu Transaksi.',
    ])
</form>

<div class="danger-zone">
    <a href="{{ route('transactions.index', ['account_id' => $account->id]) }}" class="btn btn-ghost btn-block">
        <x-icon name="list" size="18" /> Lihat Riwayat Akun Ini
    </a>
    <form action="{{ route('accounts.destroy', $account) }}" method="POST" style="margin-top: 10px;"
          onsubmit="return confirm('Yakin ingin menghapus akun ini? Semua transaksi pada akun ini juga akan ikut terhapus.')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger btn-block"><x-icon name="trash" size="18" /> Hapus Akun</button>
    </form>
</div>
@endsection
