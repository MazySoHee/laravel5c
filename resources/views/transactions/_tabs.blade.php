<nav class="pill-toggle seg-tabs" aria-label="Jenis riwayat">
    <a href="{{ route('transactions.index') }}" @if (request()->routeIs('transactions.index')) aria-current="page" @endif>Rupiah</a>
    <a href="{{ route('transactions.crypto') }}" @if (request()->routeIs('transactions.crypto')) aria-current="page" @endif>Crypto</a>
</nav>
