@extends('layouts.app')

@section('title', $holding->coinName())
@section('back', route('crypto.index'))

@section('content')
<form action="{{ route('crypto.update', $holding) }}" method="POST" class="panel form-card">
    @csrf
    @method('PUT')
    @include('crypto._form', ['submitLabel' => 'Perbarui'])
</form>

<div class="danger-zone">
    <form action="{{ route('crypto.destroy', $holding) }}" method="POST" onsubmit="return confirm('Hapus aset crypto ini?')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger btn-block"><x-icon name="trash" size="18" /> Hapus Aset</button>
    </form>
</div>
@endsection
