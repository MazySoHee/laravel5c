@extends('layouts.app')

@section('title', 'Kelola Kategori')
@section('back', route('profile'))

@section('content')
@foreach (['expense' => 'Pengeluaran', 'income' => 'Pemasukan'] as $type => $label)
    <div class="section-head" @if ($loop->first) style="margin-top: 0" @endif>
        <h2 class="section-title">{{ $label }}</h2>
        <a href="{{ route('categories.create', ['type' => $type]) }}" class="link">+ Tambah</a>
    </div>
    <section class="panel" aria-label="Kategori {{ strtolower($label) }}">
        @if (empty($categories[$type]) || $categories[$type]->isEmpty())
            <div class="empty"><span>Belum ada kategori {{ strtolower($label) }}.</span></div>
        @else
            <ul class="list">
                @foreach ($categories[$type] as $category)
                    <li>
                        <a href="{{ route('categories.edit', $category) }}" class="list-item"
                           aria-label="{{ $category->name }}, dipakai {{ $category->transactions_count }} transaksi. Ketuk untuk mengubah">
                            <span class="cat-icon {{ $type }}" aria-hidden="true"><x-cat-icon :icon="$category->icon" :label="$category->name" /></span>
                            <span class="list-body">
                                <span class="list-title">{{ $category->name }}</span>
                                <span class="list-sub">{{ $category->transactions_count }} transaksi</span>
                            </span>
                            <x-icon name="chevron-right" size="18" class="t-muted" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endforeach
@endsection
