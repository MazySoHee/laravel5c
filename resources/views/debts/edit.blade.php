@extends('layouts.app')

@section('title', $debt->person)
@section('back', route('debts.index'))

@section('content')
<form action="{{ route('debts.paid', $debt) }}" method="POST" class="panel form-card">
    @csrf
    <button type="submit" class="btn btn-block">
        @if ($debt->paid_at)
            <x-icon name="repeat" size="18" /> Tandai Belum Lunas
        @else
            <x-icon name="check" size="18" /> Tandai Lunas
        @endif
    </button>
</form>

<form action="{{ route('debts.update', $debt) }}" method="POST" class="panel form-card" style="margin-top: 14px">
    @csrf
    @method('PUT')
    <h2 class="label">Ubah catatan</h2>
    @include('debts._form', ['type' => $debt->type, 'submitLabel' => 'Perbarui'])
</form>

<div class="danger-zone">
    <form action="{{ route('debts.destroy', $debt) }}" method="POST" onsubmit="return confirm('Hapus catatan ini?')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger btn-block"><x-icon name="trash" size="18" /> Hapus Catatan</button>
    </form>
</div>
@endsection
