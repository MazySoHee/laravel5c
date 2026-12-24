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
        </header>
    @endunless

    <main class="app-main">
        @if (session('success'))
            <div class="alert alert-success" role="status">
                <x-icon name="check-circle" size="20" />
                <span>{{ session('success') }}</span>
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
</body>
</html>
