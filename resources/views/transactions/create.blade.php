@extends('layouts.app')

@section('title', 'Tambah Transaksi')
@section('sheet', true)

@section('content')
<form action="{{ route('transactions.store') }}" method="POST" enctype="multipart/form-data" class="sheet sheet-form">
    @csrf
    @include('transactions._form', ['transaction' => null, 'submitLabel' => 'Simpan Transaksi', 'closeUrl' => route('dashboard')])
</form>
@endsection
