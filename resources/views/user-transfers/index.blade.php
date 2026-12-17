@extends('layouts.app')

@section('title', 'Kirim ke Pengguna')
@section('back', route('accounts.index'))

@section('content')
@php $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 8, ',', '.'), '0'), ','); @endphp

<a href="{{ route('user-transfers.create') }}" class="btn btn-block" style="margin-bottom: 16px;">
    <x-icon name="arrow-left-right" size="18" /> Kirim Baru
</a>

<section class="panel" aria-label="Riwayat kiriman">
    @if ($transfers->isEmpty())
        <div class="empty">
            <span class="empty-icon"><x-icon name="arrow-left-right" size="26" /></span>
            <strong>Belum ada kiriman</strong>
            <span>Kirim Rupiah atau crypto ke pengguna Sakuria lain lewat nomor HP.</span>
        </div>
    @else
        <ul class="list">
            @foreach ($transfers as $t)
                @php
                    $sent = $t->sender_id === $me;
                    $other = \App\Models\UserTransfer::maskName(($sent ? $t->recipient : $t->sender)?->name);
                    $symbol = $t->coin ? (\App\Models\CryptoHolding::COINS[$t->coin][0] ?? strtoupper($t->coin)) : null;
                @endphp
                <li>
                    <div class="list-item">
                        <span class="cat-icon transfer" aria-hidden="true"><x-icon name="{{ $sent ? 'arrow-up-circle' : 'arrow-down-circle' }}" size="20" /></span>
                        <span class="list-body">
                            <span class="list-title">{{ $sent ? 'Ke' : 'Dari' }} {{ $other }}</span>
                            <span class="list-sub">{{ $t->created_at->translatedFormat('d M Y, H:i') }}{{ $t->note ? ' · ' . $t->note : '' }}</span>
                        </span>
                        <span class="amount {{ $sent ? 'is-expense' : 'is-income' }}">
                            {{ $sent ? '-' : '+' }}{{ $symbol ? $qty($t->amount) . ' ' . $symbol : 'Rp ' . number_format($t->amount, 0, ',', '.') }}
                        </span>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>

{{ $transfers->links('transactions.pagination') }}
@endsection
