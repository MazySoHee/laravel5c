{{-- Tanpa session/DB/auth: halaman ini harus tetap tampil walau aplikasi sedang bermasalah --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1D4ED8">
    <title>@yield('title') · Sakuria</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <link rel="icon" href="{{ asset('icons/icon.svg') }}" type="image/svg+xml">
    <script>
        try {
            var t = localStorage.getItem('uangku-theme');
            if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    </script>
</head>
<body>
    <main class="auth-page">
        <div class="auth-card panel error-card">
            <img src="{{ asset('icons/icon.svg') }}" alt="" width="56" height="56">
            <p class="error-code">@yield('code')</p>
            <h1 class="auth-title">@yield('title')</h1>
            <p class="page-sub">@yield('message')</p>
            <div class="error-actions">
                @yield('actions')
                <a href="{{ url('/') }}" class="btn btn-block">Kembali ke Beranda</a>
            </div>
        </div>
    </main>
</body>
</html>
