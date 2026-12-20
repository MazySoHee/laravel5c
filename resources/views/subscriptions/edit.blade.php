@extends('layouts.app')

@section('title', $item->name)
@section('back', route('subscriptions.index'))

@section('content')
<form action="{{ route('subscriptions.update', $item) }}" method="POST" class="panel form-card">
    @csrf
    @method('PUT')
    @include('subscriptions._form', ['submitLabel' => 'Perbarui'])
</form>

<div class="danger-zone">
    <form action="{{ route('subscriptions.destroy', $item) }}" method="POST"
          onsubmit="return confirm('Hentikan langganan ini? Pengeluaran yang sudah tercatat tetap ada.')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger btn-block"><x-icon name="trash" size="18" /> Hentikan Langganan</button>
    </form>
</div>
@endsection
