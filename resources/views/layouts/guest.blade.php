<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') · Sakuria</title>
    <meta name="theme-color" content="#1D4ED8">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    @include('partials.pwa')
    <script>
        try {
            var t = localStorage.getItem('uangku-theme');
            if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    </script>
</head>
<body>
    <main class="auth-page">
        <div class="auth-card panel">
            <div class="auth-brand">
                <img class="brand-mark" src="{{ asset('icons/icon.svg') }}" alt="" width="38" height="38">
                <span>Sakuria</span>
            </div>
            @if (session('success'))
                <div class="alert alert-success" role="status"><span>{{ session('success') }}</span></div>
            @endif
            @yield('content')
        </div>
    </main>
</body>
</html>
