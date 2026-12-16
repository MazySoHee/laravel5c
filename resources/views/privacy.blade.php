@extends('layouts.guest')

@section('title', 'Kebijakan Privasi')

@section('content')
{{-- shortcut: draf umum, bukan nasihat hukum; minta ditinjau sebelum rilis publik --}}
<article class="legal">
    <h1>Kebijakan Privasi</h1>
    <p class="list-sub">Berlaku sejak 12 Desember 2026</p>

    <h2>Data yang kami simpan</h2>
    <ul>
        <li>Nama, nomor HP, dan email yang kamu isi saat mendaftar. Email hanya dipakai untuk verifikasi, tautan membuat PIN baru, dan peringatan keamanan akun.</li>
        <li>PIN, yang disimpan dalam bentuk terenkripsi satu arah (hash), sehingga kami pun tidak bisa membacanya.</li>
        <li>Data keuangan yang kamu catat: akun, saldo, transaksi, kategori, anggaran, transfer, transaksi berulang, dan target tabungan.</li>
        <li>Foto struk yang kamu lampirkan. Foto disimpan privat dan hanya bisa dibuka dari akunmu.</li>
    </ul>

    <h2>Untuk apa data dipakai</h2>
    <p>Data hanya dipakai untuk menjalankan fitur Sakuria untukmu. Data keuanganmu hanya bisa dilihat oleh akunmu sendiri.
       Kami tidak menjual atau membagikan datamu kepada pihak lain, kecuali jika diwajibkan oleh hukum.</p>

    <h2>Penyimpanan &amp; keamanan</h2>
    <p>Data disimpan di server kami dan dikirim melalui koneksi terenkripsi (HTTPS). Percobaan masuk dibatasi untuk mencegah tebak-tebakan PIN.</p>

    <h2>Hakmu</h2>
    <p>Sesuai UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi, kamu berhak melihat, memperbaiki, memindahkan, dan menghapus datamu.
       Seluruh datamu bisa diunduh sebagai satu file melalui menu <strong>Saya → Unduh Semua Data Akun</strong>.
       Kamu bisa menghapus akun beserta seluruh datanya kapan saja melalui menu <strong>Saya → Hapus Akun</strong>.
       Data yang dihapus tidak bisa dikembalikan.</p>

    <h2>Kontak</h2>
    <p>Pertanyaan tentang privasi bisa dikirim ke: <strong>{{ config('app.contact_email') ?? '(belum diatur)' }}</strong></p>

    <p class="auth-switch"><a href="{{ auth()->check() ? route('profile') : route('register') }}">Kembali</a></p>
</article>
@endsection
