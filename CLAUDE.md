# Sakuria

Aplikasi catatan keuangan pribadi (Laravel 13, PHP 8.3+), mobile-first, PWA, dengan fitur crypto/Solana. Proyek tugas sekolah: **jangan** mendorong hosting, deploy, atau layanan berbayar; utamakan solusi bawaan dan lokal.

## Perintah

```bash
php artisan serve          # http://localhost:8000, akun demo 081234567890 / PIN 123456
php artisan test           # SQLite in-memory
php artisan test --filter=SavingsGoalTest
vendor/bin/pint --dirty    # format kode PHP yang diubah
php artisan migrate --seed
```

## Bahasa

- Semua teks UI, pesan validasi, flash message, komentar kode, dan pesan commit memakai **bahasa Indonesia**.
- URL publik berbahasa Indonesia (`/kirim`, `/minta-bayar`, `/saya`), nama route berbahasa Inggris (`user-transfers.index`).
- Commit: `feat: ...`, `fix: ...`, `docs: ...`, `chore: ...` dalam bahasa Indonesia, huruf kecil.

## Arsitektur

- **Blade + CSS biasa** (`public/css/style.css`), tanpa build front-end, tanpa framework JS. Halaman memakai `@extends('layouts.app')`, ikon lewat `<x-icon name="..." />`, ikon kategori `<x-cat-icon>`, logo koin `<x-coin-logo>`.
- **Isolasi data per pengguna:** model milik pengguna memakai trait `App\Models\Concerns\BelongsToUser` (global scope + isi `user_id` otomatis). Jangan menulis `where('user_id', ...)` manual; data orang lain harus 404 lewat route model binding.
- **Controller** memvalidasi langsung dengan `$request->validate([...], [pesan Indonesia])`, biasanya lewat method privat `validated()`. Tidak ada FormRequest. Redirect dengan `->with('success', '...')`.
- **Route** ada di `routes/web.php`. Route yang wajib login masuk grup `['auth', PinLock::class]`. Setiap aksi POST sensitif diberi `throttle:N,1,<nama-route>` (prefix ketiga memisahkan kuota).
- **Tugas terjadwal** didefinisikan sebagai closure di `routes/console.php` (`sakuria:recurring`, `sakuria:subscriptions`).
- **Solana** disusun manual di PHP: `app/Support/Solana.php` (base58, transaksi SOL/SPL/memo, RPC). Tidak ada SDK JavaScript. Bawaan **devnet** (`config('services.solana.send_cluster')`). Server tidak pernah memegang private key: server menyusun transaksi, wallet menandatangani, server memverifikasi di blockchain sebelum mencatat.
- Harga crypto dari CoinGecko, di-cache 5 menit, dengan fallback harga terakhir.

## Tes

- Satu file tes fitur per fitur di `tests/Feature`, `RefreshDatabase`, `actingAs(User::factory()->create())`. Selalu sertakan cek bahwa pengguna lain mendapat 404 (`phone` berbeda, mis. `089999999996`).
- HTTP eksternal (CoinGecko, RPC Solana) wajib di-`Http::fake`; lihat `CryptoTest.php` dan `SolanaSendTest.php`.
- Tanggal dipalsukan dengan `$this->travelTo(...)`.

## Jebakan

- DB pengembangan MySQL `utf8mb4_unicode_ci` menganggap **semua emoji sama**, sedangkan tes memakai SQLite. Pencocokan string khusus (emoji) dilakukan di PHP, bukan `where` SQL. Setelah migrasi data, cek data MySQL lokal dengan tinker.
- Memo on-chain: tolak emoji (mahal compute unit, transaksi bisa gagal).
- Halaman berisi data keuangan tidak boleh di-cache service worker (`public/sw.js`).
- Ekspor CSV harus aman dari formula injection; CSP di `SecurityHeaders` membatasi skrip eksternal.
- Foto struk disimpan di disk privat (`storage/app/private`), disajikan lewat controller, bukan URL publik.

## Selesai berarti

1. `php artisan test` hijau.
2. `vendor/bin/pint --dirty` dijalankan.
3. Fitur baru yang terlihat pengguna dicatat di `README.md` (bagian Fitur).
