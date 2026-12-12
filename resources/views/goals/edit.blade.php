@extends('layouts.app')

@section('title', $goal->name)
@section('back', route('goals.index'))

@section('content')
<form action="{{ route('goals.deposit', $goal) }}" method="POST" class="panel form-card">
    @csrf
    <h2 class="label">Tambah setoran</h2>
    <div class="field">
        <label class="label" for="amount">Jumlah (Rp)</label>
        <input class="input @error('amount') is-invalid @enderror" type="number" name="amount" id="amount" inputmode="decimal"
               step="1" min="1" required placeholder="100000" value="{{ old('amount') }}" autofocus
               @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
        @error('amount') <div class="error-text" id="amount-error">{{ $message }}</div> @enderror
    </div>
    <button type="submit" class="btn btn-block"><x-icon name="plus" size="18" /> Setor</button>
</form>

<form action="{{ route('goals.update', $goal) }}" method="POST" class="panel form-card" style="margin-top: 14px">
    @csrf
    @method('PUT')
    <h2 class="label">Ubah target</h2>
    @include('goals._form', ['submitLabel' => 'Perbarui Target'])
</form>

<div class="danger-zone">
    <form action="{{ route('goals.destroy', $goal) }}" method="POST" onsubmit="return confirm('Hapus target ini?')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger btn-block"><x-icon name="trash" size="18" /> Hapus Target</button>
    </form>
</div>
@endsection
