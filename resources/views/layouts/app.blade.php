<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#1D4ED8">
    <title>@yield('title', 'Sakuria')</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    @include('partials.pwa')
    {{-- Terapkan tema tersimpan sedini mungkin (mengurangi kedip) --}}
    <script>
        try {
            var t = localStorage.getItem('uangku-theme');
            if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    </script>
</head>
<body @hasSection('sheet') class="is-sheet" @endif>
<div class="phone">
    {{-- Beranda punya header sendiri; halaman lain pakai bar atas, tombol kembali hanya di sub-halaman --}}
    {{-- Form (mode panel) tampil tanpa bar atas & navigasi --}}
    @unless (request()->routeIs('dashboard') || View::hasSection('sheet'))
        <header class="app-bar">
            @hasSection('back')
                <a href="@yield('back')" class="icon-btn" aria-label="Kembali"><x-icon name="arrow-left" /></a>
            @endif
            <h1 class="app-bar-title">@yield('title')</h1>
            @auth
                <button type="button" class="icon-btn app-bar-end" data-money-toggle aria-label="Sembunyikan saldo" aria-pressed="false">
                    <x-icon name="eye" data-eye="show" />
                    <x-icon name="eye-off" data-eye="hide" hidden />
                </button>
            @endauth
        </header>
    @endunless

    <main class="app-main">
        @if (session('success'))
            <div class="alert alert-success" role="status">
                <x-icon name="check-circle" size="20" />
                <span>{{ session('success') }}</span>
                @if (session('undo'))
                    <form action="{{ session('undo') }}" method="POST" class="alert-action">
                        @csrf
                        <button type="submit" class="btn-link">Urungkan</button>
                    </form>
                @endif
            </div>
        @endif

        @if (session('info'))
            <div class="alert alert-warn" role="status">
                <x-icon name="alert-circle" size="20" />
                <span>{{ session('info') }}</span>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-error" role="alert">
                <x-icon name="alert-circle" size="20" />
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @yield('content')
    </main>

    @php
        $tabs = [
            ['dashboard', 'dashboard', 'home', 'Beranda'],
            ['transactions.index', ['transactions.index', 'transactions.crypto'], 'list', 'Riwayat'],
            null, // tombol tambah di tengah
            ['accounts.index', ['accounts.*', 'transfers.*', 'crypto.*', 'user-transfers.*'], 'wallet', 'Akun'],
            ['profile', 'profile', 'user', 'Saya'],
        ];
    @endphp
    @unless (View::hasSection('sheet'))
    <nav class="tabbar" aria-label="Menu utama">
        @foreach ($tabs as $tab)
            @if ($tab === null)
                <a href="{{ route('transactions.create') }}" class="tab-fab" aria-label="Tambah transaksi">
                    <x-icon name="plus" size="28" />
                </a>
            @else
                @php $active = request()->routeIs(...(array) $tab[1]); @endphp
                <a href="{{ route($tab[0]) }}" class="tab {{ $active ? 'is-active' : '' }}"
                   @if ($active) aria-current="page" @endif>
                    <x-icon :name="$tab[2]" size="22" />
                    <span>{{ $tab[3] }}</span>
                </a>
            @endif
        @endforeach
    </nav>
    @endunless
</div>

{{-- Sembunyikan nominal di semua halaman; pilihan diingat di browser. Tombolnya di Beranda dan bar atas. --}}
<script>
    (function () {
        var root = document.querySelector('.app-main');
        var RP = /Rp\s?-?[\d.,]+/g;
        var original = new WeakMap(); // teks asli per node, agar bisa dikembalikan
        var nodes = [];
        if (root) {
            var walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
            for (var n; (n = walk.nextNode());) {
                if (n.parentElement.closest('[data-mask]') || RP.test(n.nodeValue)) nodes.push(n);
                RP.lastIndex = 0;
            }
            root.querySelectorAll('[aria-label*="Rp"], [title*="Rp"]').forEach(function (el) { nodes.push(el); });
        }
        function mask(text, el) {
            var custom = el && el.closest('[data-mask]');
            return custom ? custom.dataset.mask : text.replace(RP, 'Rp ******');
        }
        function apply(hidden) {
            document.documentElement.dataset.moneyHidden = hidden ? '1' : '0';
            document.dispatchEvent(new Event('money-visibility')); // untuk grafik yang digambar di canvas
            nodes.forEach(function (n) {
                if (n.nodeType === 3) {
                    if (!original.has(n)) original.set(n, n.nodeValue);
                    n.nodeValue = hidden ? mask(original.get(n), n.parentElement) : original.get(n);
                } else {
                    ['aria-label', 'title'].forEach(function (attr) {
                        var key = 'real' + attr.replace('-', '');
                        if (!n.hasAttribute(attr)) return;
                        if (n.dataset[key] === undefined) n.dataset[key] = n.getAttribute(attr);
                        n.setAttribute(attr, hidden ? n.dataset[key].replace(RP, 'Rp disembunyikan') : n.dataset[key]);
                    });
                }
            });
            document.querySelectorAll('[data-money-toggle]').forEach(function (btn) {
                // SVG tidak punya properti .hidden, jadi pakai atribut
                btn.querySelector('[data-eye="show"]').toggleAttribute('hidden', hidden);
                btn.querySelector('[data-eye="hide"]').toggleAttribute('hidden', !hidden);
                btn.setAttribute('aria-pressed', hidden ? 'true' : 'false');
                btn.setAttribute('aria-label', hidden ? 'Tampilkan saldo' : 'Sembunyikan saldo');
            });
        }
        var hidden = false;
        try { hidden = localStorage.getItem('uangku-hide-money') === '1'; } catch (e) {}
        if (hidden) apply(true);
        document.querySelectorAll('[data-money-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                hidden = !hidden;
                apply(hidden);
                try { localStorage.setItem('uangku-hide-money', hidden ? '1' : '0'); } catch (e) {}
            });
        });
    })();
</script>
</body>
</html>
