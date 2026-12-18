@extends('layouts.app')

@section('title', 'Minta Bayar')
@section('back', route('user-transfers.index'))

@section('content')
@php $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 9, ',', '.'), '0'), ','); @endphp

@if (! $wallet)
    <section class="panel empty">
        <span class="empty-icon"><x-icon name="wallet" size="26" /></span>
        <strong>Tautkan wallet dulu</strong>
        <span>Pembayaran masuk langsung ke wallet yang kamu tautkan di menu Saya. Sakuria tidak pernah memegang dana.</span>
        <a href="{{ route('profile') }}" class="btn"><x-icon name="user" size="18" /> Buka Menu Saya</a>
    </section>
@else
    <form class="panel form-card" method="POST" action="{{ route('payment-requests.store') }}" novalidate>
        @csrf
        <p class="hint" style="margin-bottom: 12px">Buat QR <strong>Solana Pay</strong>. Pembayar cukup scan dengan Phantom atau Solflare, lalu Sakuria mendeteksi pembayarannya di blockchain.
            @if ($cluster !== 'mainnet') Mode uji coba ({{ $cluster }}): pembayar perlu menyalakan Testnet Mode di wallet. @endif
        </p>

        @if (count($coins) > 1)
            <div class="pill-toggle" role="radiogroup" aria-label="Koin" style="margin-bottom: 12px">
                @foreach ($coins as $id => $symbol)
                    <input type="radio" name="coin" id="coin_{{ $id }}" value="{{ $id }}" @checked(old('coin', 'solana') === $id)>
                    <label for="coin_{{ $id }}">{{ $symbol }}</label>
                @endforeach
            </div>
        @else
            <input type="hidden" name="coin" value="solana">
        @endif

        <div class="field">
            <label class="label" for="amount">Jumlah</label>
            <input class="input" type="number" name="amount" id="amount" inputmode="decimal" step="any" min="0" placeholder="0" required
                   value="{{ old('amount') }}" aria-describedby="amount-error" @error('amount') aria-invalid="true" @enderror>
            @error('amount') <div class="error-text" id="amount-error">{{ $message }}</div> @enderror
        </div>

        <div class="field">
            <label class="label" for="note">Catatan <span class="label-opt">(opsional, terlihat oleh pembayar)</span></label>
            <input class="input" type="text" name="note" id="note" maxlength="100" placeholder="Contoh: patungan makan" value="{{ old('note') }}">
        </div>

        <button type="submit" class="btn btn-block"><x-icon name="arrow-down-circle" size="18" /> Buat QR</button>
    </form>
@endif

@if ($requests->isNotEmpty())
    <section class="panel" aria-label="Permintaan bayar" style="margin-top: 16px">
        <ul class="list">
            @foreach ($requests as $pr)
                <li>
                    <a class="list-item" href="{{ route('payment-requests.show', $pr) }}">
                        <span class="cat-icon transfer" aria-hidden="true"><x-icon name="{{ $pr->paid_at ? 'arrow-down-circle' : 'wallet' }}" size="20" /></span>
                        <span class="list-body">
                            <span class="list-title">{{ $pr->paid_at ? 'Lunas' : 'Menunggu pembayaran' }}</span>
                            <span class="list-sub">{{ $pr->created_at->translatedFormat('d M Y, H:i') }}{{ $pr->note ? ' · ' . $pr->note : '' }}{{ $pr->network !== 'mainnet' ? ' · ' . $pr->network : '' }}</span>
                        </span>
                        <span class="amount {{ $pr->paid_at ? 'is-income' : '' }}">{{ $pr->paid_at ? '+' : '' }}{{ $qty($pr->amount) }} {{ $pr->symbol() }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
@endsection
