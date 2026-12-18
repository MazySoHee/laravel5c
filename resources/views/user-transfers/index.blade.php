@extends('layouts.app')

@section('title', 'Kirim ke Pengguna')
@section('back', route('accounts.index'))

@section('content')
@php $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 8, ',', '.'), '0'), ','); @endphp

<a href="{{ route('solana-send.create') }}" class="btn btn-block">
    <x-icon name="wallet" size="18" /> Kirim Crypto dari Wallet
</a>
<a href="{{ route('payment-requests.index') }}" class="btn btn-ghost btn-block" style="margin-top: 10px">
    <x-icon name="arrow-down-circle" size="18" /> Minta Bayar (QR Solana Pay)
</a>
<a href="{{ route('user-transfers.create') }}" class="btn btn-ghost btn-block" style="margin: 10px 0 16px;">
    <x-icon name="arrow-left-right" size="18" /> Catat Kiriman (Rupiah/Crypto)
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
                    $otherUser = $sent ? $t->recipient : $t->sender;
                    $short = $t->to_address ? substr($t->to_address, 0, 4) . '…' . substr($t->to_address, -4) : null;
                    // On-chain: pengirim melihat alamat tujuan; nama penerima hanya bila ia mengizinkan kiriman SOL
                    $other = match (true) {
                        ! $t->tx_signature => \App\Models\UserTransfer::maskName($otherUser?->name),
                        $sent => $short . ($otherUser?->solana_receive ? ' (' . \App\Models\UserTransfer::maskName($otherUser->name) . ')' : ''),
                        default => \App\Models\UserTransfer::maskName($otherUser?->name),
                    };
                    $symbol = $t->coin ? (\App\Models\CryptoHolding::COINS[$t->coin][0] ?? strtoupper($t->coin)) : null;
                @endphp
                <li>
                    <div class="list-item">
                        <span class="cat-icon transfer" aria-hidden="true"><x-icon name="{{ $sent ? 'arrow-up-circle' : 'arrow-down-circle' }}" size="20" /></span>
                        <span class="list-body">
                            <span class="list-title">{{ $sent ? 'Ke' : 'Dari' }} {{ $other }}</span>
                            <span class="list-sub">
                                {{ $t->created_at->translatedFormat('d M Y, H:i') }}{{ $t->note ? ' · ' . $t->note : '' }}
                                @if ($t->tx_signature)
                                    · <a href="{{ $t->explorerUrl() }}" target="_blank" rel="noopener">On-chain{{ $t->network !== 'mainnet' ? ' (' . $t->network . ')' : '' }}</a>
                                @else
                                    · Catatan
                                @endif
                            </span>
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
