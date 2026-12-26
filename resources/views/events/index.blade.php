@extends('layouts.app')

@section('title', 'Acara')
@section('back', route('profile'))

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.'); @endphp

<p class="page-sub" style="margin-bottom: 12px">Tambahkan tagar di catatan transaksi, misalnya <strong>hotel 500rb #LiburanBali</strong>, untuk melihat total satu acara walau kategorinya berbeda-beda.</p>

@if ($events->isEmpty())
    <section class="panel"><div class="empty"><span class="empty-icon"><x-icon name="tag" size="26" /></span>
        <span>Belum ada acara. Tulis tagar seperti #Nikahan atau #MudikLebaran di catatan transaksi.</span></div></section>
@else
    <ul class="panel list" aria-label="Daftar acara">
        @foreach ($events as $e)
            <li>
                <a href="{{ route('events.show', $e['tag']) }}" class="list-item">
                    <span class="cat-icon" aria-hidden="true"><x-icon name="tag" /></span>
                    <span class="list-body">
                        <span class="list-title">#{{ $e['label'] }}</span>
                        <span class="list-sub">{{ $e['count'] }} transaksi · {{ $e['first']->translatedFormat('j M') }}{{ $e['first']->isSameDay($e['last']) ? '' : ' – ' . $e['last']->translatedFormat('j M Y') }}</span>
                    </span>
                    <span class="amount money is-expense">-{{ $rp($e['expense']) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
@endsection
