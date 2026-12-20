---
name: fitur-sakuria
description: Langkah membuat atau mengubah fitur di aplikasi Sakuria (model, migrasi, controller, route, view Blade, tes). Pakai saat pengguna minta "tambah fitur", "bikin halaman", "buat menu baru", atau mengubah alur CRUD di proyek ini.
---

# Membuat fitur di Sakuria

Ikuti pola fitur yang sudah ada. Contoh rujukan paling ringkas: **Target Tabungan** (`SavingsGoal`).

| Bagian | Rujukan |
|---|---|
| Model | `app/Models/SavingsGoal.php` |
| Controller | `app/Http/Controllers/SavingsGoalController.php` |
| View | `resources/views/goals/{index,create,edit}.blade.php` |
| Tes | `tests/Feature/SavingsGoalTest.php` |

## Langkah

1. **Migrasi** `database/migrations/YYYY_MM_DD_HHMMSS_create_<tabel>_table.php` dengan `foreignId('user_id')->constrained()->cascadeOnDelete()` supaya hapus akun ikut menghapus datanya. Uang memakai `decimal(15, 2)`.
2. **Model** pakai `use BelongsToUser;` (dari `App\Models\Concerns`). Isi `$fillable` dan `casts()`. Logika hitung (persen, sisa, dll.) taruh di method model, bukan di view.
3. **Controller** resource biasa. Validasi lewat method privat `validated(Request $request)` dengan pesan error bahasa Indonesia. Redirect ke index dengan `->with('success', '...')`. Jangan filter `user_id` manual.
4. **Route** di `routes/web.php`, di dalam grup `['auth', PinLock::class]`. URL Indonesia, nama route Inggris. Aksi POST yang bisa disalahgunakan diberi `->middleware('throttle:N,1,<nama-route>')`.
5. **View** `@extends('layouts.app')`, ikon `<x-icon>`, kelas CSS yang sudah ada di `public/css/style.css` (cari dulu sebelum menambah kelas baru). Sertakan keadaan kosong (`empty-icon`). Nominal pakai format `Rp 1.234.567`.
6. **Menu**: tambahkan pintasan di Beranda/menu Akun bila perlu (lihat `resources/views/dashboard.blade.php` dan `layouts/app.blade.php`).
7. **Ekspor data**: bila tabel baru menyimpan data pengguna, tambahkan ke `AuthController::exportData` (hak portabilitas UU PDP).
8. **Tes** di `tests/Feature/<Fitur>Test.php`:
   - alur utama (buat, ubah, hapus) dan validasi gagal (`assertSessionHasErrors`);
   - pengguna lain mendapat `assertNotFound()` dan tidak melihat datanya;
   - HTTP eksternal di-`Http::fake`, tanggal di-`travelTo`.
9. Jalankan `php artisan test` lalu `vendor/bin/pint --dirty`.
10. Tambahkan satu poin di bagian **Fitur** `README.md`.

## Fitur Solana / crypto

- Pakai helper di `app/Support/Solana.php`; jangan tambah SDK atau library JS.
- Server tidak pernah menyimpan atau meminta private key. Pola: server menyusun transaksi → wallet menandatangani (`resources/views/partials/solana-sign.blade.php`) → server verifikasi on-chain → baru dicatat.
- Jaringan dari `config('services.solana.send_cluster')` (bawaan devnet). Jangan hardcode mainnet.
- Panggilan RPC dibatasi frekuensinya (cache/throttle), dan semua tes memalsukan RPC.

## Jangan

- Menambah dependency Composer/npm untuk hal yang bisa beberapa baris.
- Mencocokkan emoji lewat SQL `where` (MySQL lokal menganggap semua emoji sama).
- Menyarankan hosting/deploy atau layanan berbayar kecuali pengguna memintanya.
