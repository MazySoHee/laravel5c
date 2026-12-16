@extends('layouts.guest')

@section('title', 'Syarat & Ketentuan')

@section('content')
{{-- shortcut: draf umum, bukan nasihat hukum; minta ditinjau sebelum rilis publik --}}
<article class="legal">
    <h1>Syarat &amp; Ketentuan</h1>
    <p class="list-sub">Berlaku sejak 16 Desember 2026</p>

    <p>Dengan mendaftar atau memakai Sakuria, kamu menyetujui syarat berikut. Jika tidak setuju, mohon jangan memakai Sakuria.</p>

    <h2>Tentang Sakuria</h2>
    <p>Sakuria adalah aplikasi untuk mencatat keuangan pribadi. Sakuria <strong>bukan</strong> bank, dompet digital, atau layanan pembayaran:
       Sakuria tidak menyimpan, memindahkan, atau mengelola uang sungguhan. Semua saldo dan transaksi di Sakuria adalah catatan yang kamu isi sendiri.</p>

    <h2>Akun dan PIN</h2>
    <ul>
        <li>Kamu wajib mengisi data yang benar, terutama email, karena email dipakai untuk membuat PIN baru.</li>
        <li>Jaga kerahasiaan PIN-mu dan jangan berikan kepada siapa pun. Kami tidak akan pernah meminta PIN-mu.</li>
        <li>Kamu bertanggung jawab atas semua aktivitas yang terjadi di akunmu.</li>
        <li>Setelah beberapa kali PIN salah, akun dikunci sementara untuk melindungimu.</li>
    </ul>

    <h2>Penggunaan yang dilarang</h2>
    <p>Kamu tidak boleh memakai Sakuria untuk melanggar hukum, mengunggah konten yang melanggar hukum atau hak orang lain,
       mencoba masuk ke akun orang lain, atau mengganggu dan membebani layanan secara sengaja.
       Kami dapat menangguhkan atau menghapus akun yang melanggar ketentuan ini.</p>

    <h2>Bukan nasihat keuangan</h2>
    <p>Anggaran, laporan, dan target tabungan di Sakuria hanya alat bantu. Semua angka dihitung dari data yang kamu masukkan
       dan bukan nasihat keuangan, investasi, atau pajak. Keputusan keuangan sepenuhnya tanggung jawabmu.</p>

    <h2>Ketersediaan layanan</h2>
    <p>Sakuria disediakan "sebagaimana adanya". Kami berusaha agar layanan selalu berjalan dan data aman, tetapi tidak menjamin
       layanan bebas gangguan atau bebas kesalahan. Kami dapat mengubah, menambah, atau menghentikan fitur sewaktu-waktu.
       Kami menyarankan kamu mengunduh catatan secara berkala lewat fitur ekspor CSV.</p>

    <h2>Batas tanggung jawab</h2>
    <p>Sejauh diizinkan hukum, kami tidak bertanggung jawab atas kerugian yang timbul dari pemakaian Sakuria, kesalahan pencatatan,
       atau akses ke akunmu yang terjadi karena PIN-mu diketahui orang lain.</p>

    <h2>Data pribadi</h2>
    <p>Cara kami mengumpulkan dan melindungi datamu dijelaskan di <a href="{{ route('privacy') }}">Kebijakan Privasi</a>.</p>

    <h2>Menghapus akun</h2>
    <p>Kamu bisa berhenti memakai Sakuria dan menghapus akun beserta seluruh datanya kapan saja melalui menu <strong>Saya → Hapus Akun</strong>.</p>

    <h2>Perubahan syarat</h2>
    <p>Syarat ini dapat kami perbarui. Perubahan penting akan diberitahukan lewat aplikasi atau email.
       Jika kamu tetap memakai Sakuria setelah perubahan berlaku, kamu dianggap menyetujuinya.</p>

    <h2>Hukum yang berlaku</h2>
    <p>Syarat ini tunduk pada hukum Negara Republik Indonesia.</p>

    <h2>Kontak</h2>
    <p>Pertanyaan tentang syarat ini bisa dikirim ke: <strong>{{ config('app.contact_email') ?? '(belum diatur)' }}</strong></p>

    <p class="auth-switch"><a href="{{ auth()->check() ? route('profile') : route('register') }}">Kembali</a></p>
</article>
@endsection
