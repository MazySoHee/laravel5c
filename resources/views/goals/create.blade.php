@extends('layouts.app')

@section('title', 'Buat Target')
@section('back', route('goals.index'))

@section('content')
<form action="{{ route('goals.store') }}" method="POST" class="panel form-card">
    @csrf
    @include('goals._form', ['goal' => null, 'submitLabel' => 'Simpan Target'])
</form>
@endsection
