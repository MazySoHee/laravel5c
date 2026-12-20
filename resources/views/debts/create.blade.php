@extends('layouts.app')

@section('title', 'Catat Utang/Piutang')
@section('back', route('debts.index'))

@section('content')
<form action="{{ route('debts.store') }}" method="POST" class="panel form-card">
    @csrf
    @include('debts._form', ['debt' => null, 'submitLabel' => 'Simpan'])
</form>
@endsection
