@extends('layouts.app')

@section('title', 'Tambah Aset Crypto')
@section('back', route('crypto.index'))

@section('content')
<form action="{{ route('crypto.store') }}" method="POST" class="panel form-card">
    @csrf
    @include('crypto._form', ['holding' => null, 'submitLabel' => 'Simpan'])
</form>
@endsection
