<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1D4ED8">
    <title>Sakuria · Catatan keuangan pribadi bernuansa nusantara</title>
    <meta name="description" content="Sakuria membantu mencatat pemasukan, pengeluaran, dan anggaran bulanan dari HP. Gratis, dalam bahasa Indonesia.">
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
<div class="landing">
    <header class="landing-nav">
        <a href="{{ route('home') }}" class="auth-brand landing-brand">
            <img class="brand-mark" src="{{ asset('icons/icon.svg') }}" alt="" width="38" height="38">
            <span>Sakuria</span>
        </a>
        <a href="{{ route('login') }}" class="btn btn-ghost">Masuk</a>
    </header>

    <main>
        <section class="landing-hero">
            <p class="landing-kicker">Catatan keuangan pribadi</p>
            <h1>Isi saku tertata, hati pun tenang.</h1>
            <p class="landing-lead">
                Catat pemasukan dan pengeluaran, pantau saldo semua dompet dan rekening,
                dan atur anggaran bulanan. Langsung dari HP, dalam bahasa Indonesia.
            </p>
            <div class="landing-cta">
                <a href="{{ route('register') }}" class="btn">Daftar Gratis</a>
                <a href="{{ route('login') }}" class="btn btn-ghost">Sudah punya akun</a>
            </div>
        </section>

        <section aria-labelledby="fitur-title">
            <h2 id="fitur-title" class="sr-only">Fitur</h2>
            <ul class="landing-features">
                <li class="panel">
                    <span class="cat-icon" aria-hidden="true"><x-icon name="wallet" /></span>
                    <div><h3>Semua dompet di satu tempat</h3><p>Uang tunai, rekening bank, dan e-wallet tampil sebagai kartu. Saldo diperbarui otomatis setiap transaksi.</p></div>
                </li>
                <li class="panel">
                    <span class="cat-icon" aria-hidden="true"><x-icon name="target" /></span>
                    <div><h3>Anggaran bulanan</h3><p>Tentukan batas per kategori dan dapat peringatan sebelum pengeluaran kebablasan.</p></div>
                </li>
                <li class="panel">
                    <span class="cat-icon" aria-hidden="true"><x-icon name="bar-chart" /></span>
                    <div><h3>Laporan yang mudah dibaca</h3><p>Lihat ke mana uangmu pergi setiap bulan lewat grafik sederhana.</p></div>
                </li>
                <li class="panel">
                    <span class="cat-icon" aria-hidden="true"><x-icon name="shield" /></span>
                    <div><h3>Datamu milikmu</h3><p>Masuk dengan PIN, data hanya terlihat olehmu, dan bisa kamu hapus kapan saja.</p></div>
                </li>
            </ul>
        </section>

        <section class="landing-install panel">
            <span class="cat-icon" aria-hidden="true"><x-icon name="smartphone" /></span>
            <div>
                <h3>Pasang di layar utama</h3>
                <p>Buka Sakuria di browser HP, lalu pilih <strong>Tambahkan ke Layar Utama</strong> agar terasa seperti aplikasi.</p>
            </div>
        </section>
    </main>

    <footer class="landing-foot">
        <span>&copy; {{ date('Y') }} Sakuria</span>
        <a href="{{ route('terms') }}">Syarat &amp; Ketentuan</a>
        <a href="{{ route('privacy') }}">Kebijakan Privasi</a>
    </footer>
</div>
</body>
</html>
