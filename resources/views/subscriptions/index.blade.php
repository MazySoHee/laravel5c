@extends('layouts.app')

@section('title', 'Langganan')
@section('back', route('profile'))

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.'); @endphp

@if ($items->isEmpty())
    <p class="page-sub" style="margin-bottom: 12px">Catat Netflix, Spotify, iCloud, dan langganan lain. Tagihannya dicatat otomatis dan kamu diingatkan sebelum jatuh tempo.</p>
    <section class="panel">
        <div class="empty">
            <span class="empty-icon"><x-icon name="repeat" size="26" /></span>
            <strong>Belum ada langganan</strong>
            <span>Tambahkan langganan pertamamu.</span>
        </div>
    </section>
@else
    <section class="panel summary" aria-label="Total biaya langganan">
        <div class="summary-label">Biaya Langganan per Bulan</div>
        <div class="summary-value">{{ $rp($monthlyTotal) }}</div>
        <p class="list-sub">{{ $items->count() }} langganan aktif · sekitar {{ $rp($monthlyTotal * 12) }} per tahun</p>
    </section>

    <ul class="panel list" aria-label="Daftar langganan" style="margin-top: 14px">
        @foreach ($items as $item)
            @php $days = (int) today()->diffInDays($item->next_billing_on); @endphp
            <li>
                <a href="{{ route('subscriptions.edit', $item) }}" class="list-item">
                    <span class="cat-icon expense" aria-hidden="true"><x-icon name="repeat" /></span>
                    <span class="list-body">
                        <span class="list-title">{{ $item->name }}</span>
                        <span class="list-sub">
                            {{ $item->next_billing_on->translatedFormat('j M Y') }}
                            ({{ $days === 0 ? 'hari ini' : ($days === 1 ? 'besok' : "$days hari lagi") }})
                            · {{ $item->account->name }}
                        </span>
                    </span>
                    <span class="amount is-expense">
                        {{ $rp($item->amount) }}<span class="list-sub">/{{ $item->cycle === 'yearly' ? 'thn' : 'bln' }}</span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
@endif

<a href="{{ route('subscriptions.create') }}" class="btn btn-block" style="margin-top: 16px"><x-icon name="plus" size="18" /> Tambah Langganan</a>
@endsection
