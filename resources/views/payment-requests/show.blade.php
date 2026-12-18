@extends('layouts.app')

@section('title', 'Minta Bayar')
@section('back', route('payment-requests.index'))

@section('content')
@php $amount = rtrim(rtrim(number_format((float) $pr->amount, 9, ',', '.'), '0'), ',') . ' ' . $pr->symbol(); @endphp

<section class="panel" style="text-align: center">
    <div class="list-sub">{{ $pr->note ?: 'Permintaan bayar' }}</div>
    <div style="font-size: 1.75rem; font-weight: 700; margin: 4px 0 12px">{{ $amount }}</div>

    <div id="pay-paid" @if (! $pr->paid_at) hidden @endif>
        <div class="alert alert-success" role="status"><x-icon name="arrow-down-circle" size="20" /> <span>Pembayaran diterima dan terverifikasi di blockchain.</span></div>
        @if ($pr->paid_at)
            <p class="hint">Dari {{ substr($pr->payer, 0, 4) }}…{{ substr($pr->payer, -4) }}, {{ $pr->paid_at->translatedFormat('d M Y, H:i') }} ·
                <a href="{{ $pr->explorerUrl() }}" target="_blank" rel="noopener">Lihat di Explorer</a></p>
        @endif
    </div>

    @if ($qr)
        <div id="pay-pending">
            <img src="{{ $qr }}" alt="QR Solana Pay untuk membayar {{ $amount }}" width="240" height="240" style="background: #fff; padding: 8px; border-radius: 12px; max-width: 100%">
            <p class="hint" style="margin: 8px 0">Scan dengan kamera di Phantom atau Solflare{{ $pr->network !== 'mainnet' ? ' (Testnet Mode, ' . $pr->network . ')' : '' }}.</p>
            <a href="{{ $url }}" class="btn btn-block"><x-icon name="wallet" size="18" /> Buka di Wallet</a>
            <p class="hint" id="pay-status" aria-live="polite" style="margin-top: 12px">Menunggu pembayaran…</p>
            <p class="list-sub">Ke wallet {{ substr($pr->recipient, 0, 4) }}…{{ substr($pr->recipient, -4) }}</p>
        </div>
    @endif
</section>

<form method="POST" action="{{ route('payment-requests.destroy', $pr) }}" style="margin-top: 12px" onsubmit="return confirm('Hapus permintaan bayar ini dari Sakuria?')">
    @csrf @method('DELETE')
    <button type="submit" class="btn btn-ghost btn-block">Hapus</button>
</form>

@if ($qr)
    <script>
        (function () {
            var status = document.getElementById('pay-status'), tries = 0;
            async function poll() {
                try {
                    var res = await fetch('{{ route('payment-requests.status', $pr) }}', { headers: { 'Accept': 'application/json' } });
                    if (res.ok && (await res.json()).paid) { location.reload(); return; }
                } catch (e) {}
                // Setiap 3 detik selama 10 menit, lalu berhenti agar tidak membebani RPC
                if (++tries < 200) setTimeout(poll, 3000);
                else status.textContent = 'Berhenti mengecek otomatis. Muat ulang halaman setelah pembayaran dikirim.';
            }
            setTimeout(poll, 3000);
        })();
    </script>
@endif
@endsection
