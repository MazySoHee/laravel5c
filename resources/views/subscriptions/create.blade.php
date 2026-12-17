@extends('layouts.app')

@section('title', 'Tambah Langganan')
@section('back', route('subscriptions.index'))

@section('content')
@if ($accounts->isEmpty())
    <a href="{{ route('accounts.create') }}" class="panel budget-alert">
        <x-icon name="plus" size="20" />
        <span class="list-body"><span class="list-title">Tambah kartu dulu</span><span class="list-sub">Langganan perlu akun untuk membayarnya</span></span>
    </a>
@else
    <form action="{{ route('subscriptions.store') }}" method="POST" class="panel form-card">
        @csrf
        @include('subscriptions._form', ['item' => null, 'submitLabel' => 'Simpan'])
    </form>
@endif
@endsection
