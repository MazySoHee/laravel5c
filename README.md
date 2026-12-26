<p align="center"><img src="public/icons/icon.svg" width="96" alt="Logo Sakuria"></p>

<h1 align="center">Sakuria</h1>

<p align="center">Catatan keuangan pribadi berbasis web, mobile-first, dengan nuansa batik mega mendung.</p>

Sakuria membantu mencatat pemasukan dan pengeluaran, memantau saldo semua dompet dan rekening, mengatur anggaran bulanan, dan menabung untuk target tertentu. Antarmukanya berbahasa Indonesia dan dirancang untuk layar HP, dan bisa dipasang ke layar utama sebagai PWA.

## Fitur

**Keuangan**
- **Kartu dompet:** uang tunai, rekening bank, dan e-wallet tampil sebagai kartu bertumpuk. Saldo diperbarui otomatis di setiap transaksi.
- **Transaksi:** pemasukan dan pengeluaran per kategori, dengan catatan dan **foto struk** opsional (disimpan privat).
- **Catat cepat:** ketik "kopi 25rb", "bensin 1,5jt", atau "+gaji 5jt" di Beranda. Kategori dan akun ditebak dari transaksi dengan keterangan serupa sehingga langsung tersimpan; bila belum ada riwayatnya, form lengkap terbuka sudah terisi dan cukup pilih kategori sekali.
- **Anggaran 50/30/20:** halaman Anggaran menyarankan pembagian rata-rata pemasukan 3 bulan terakhir: 50% kebutuhan, 30% keinginan, 20% tabungan. Tombol "Terapkan ke kategori" membagi jatah itu ke kategori sesuai kebiasaan belanjamu.
- **Urungkan hapus:** setelah menghapus transaksi muncul tombol "Urungkan" yang mengembalikan transaksi, saldo, dan foto struknya. Transaksi terhapus disimpan 10 menit, lalu dihapus permanen oleh `model:prune` (dijadwalkan tiap 10 menit).
- **Kategori otomatis di form transaksi:** saat mengetik catatan di form Tambah Transaksi, kategori dan akun langsung terpilih dari transaksi serupa (selama belum dipilih sendiri), lengkap dengan keterangan bahwa pilihan itu tebakan.
- **Transaksi favorit:** centang "Simpan sebagai favorit" saat menambah transaksi (misalnya parkir atau bensin), lalu catat ulang dengan sekali ketuk dari Beranda. Maksimal 8 favorit, diatur di menu Saya → Transaksi Favorit.
- **Riwayat dan filter:** filter per bulan, tipe, akun, dan kategori, plus **pencarian** lewat keterangan.
- **Transfer antar akun:** saldo kedua akun disesuaikan, dan transfer bisa dibatalkan.
- **Transaksi berulang:** gaji, kos, dan langganan dicatat otomatis setiap bulan (tanggal 1–28).
- **Penyesuaian saldo:** mengubah saldo di form akun dicatat sebagai transaksi "Penyesuaian Saldo", jadi riwayat tetap akurat.
- **Anggaran bulanan:** batas per kategori pengeluaran, dengan peringatan "hampir habis" (80%) dan "terlampaui".
- **Wawasan bulan ini:** Beranda menampilkan maksimal tiga wawasan: naik/turun pengeluaran dibanding periode yang sama bulan lalu (tanggal 1 s.d. hari ini), kategori yang paling naik, kategori terbesar, atau rata-rata per hari. Dihitung dari transaksi sendiri, tanpa layanan luar.
- **Perkiraan saldo akhir bulan:** saldo sekarang ditambah pemasukan terjadwal, dikurangi tagihan langganan dan transaksi berulang yang belum dicatat, serta rata-rata belanja harian (di luar tagihan) dikali sisa hari. Kartunya berubah merah bila saldo diperkirakan tidak cukup.
- **Peringatan harga koin:** di halaman detail koin, buat peringatan "naik ke" atau "turun ke" harga tertentu (maks. 10 aktif). Saat tercapai, muncul pemberitahuan di Beranda, dan bila penjadwal berjalan (`sakuria:price-alerts`, tiap 5 menit) juga dikirim ke email terverifikasi.
- **Dana darurat:** di halaman Kekayaan Bersih, berapa bulan saldo semua akun bisa menutup rata-rata pengeluaran 3 bulan terakhir (penyesuaian saldo tidak dihitung), dengan patokan minimal 3 bulan dan ideal 6 bulan serta kekurangannya dalam Rupiah.
- **Pencarian global:** tombol cari di Beranda mencari sekaligus di transaksi (keterangan atau kategori), akun, utang-piutang, langganan, dan target tabungan.
- **Kekayaan bersih:** saldo semua akun + nilai crypto + piutang − utang dalam satu angka (Saya → Kekayaan Bersih), lengkap dengan rincian dan tren 6 bulan yang dihitung mundur dari transaksi dan utang-piutang.
- **Acara (tagar):** tulis tagar di catatan transaksi, mis. "hotel 500rb #LiburanBali", lalu buka Saya → Acara untuk melihat total satu acara lintas kategori, rinciannya per kategori, dan daftar transaksinya. Tagar tidak membedakan huruf besar/kecil dan ikut bekerja di catat cepat.
- **Cetak laporan bulanan:** tombol "Cetak / simpan PDF" di halaman Laporan. Tampilan cetak tanpa menu dan tombol, dengan kepala laporan (bulan, nama, waktu cetak); pilih "Simpan sebagai PDF" di dialog cetak untuk berkas PDF.
- **Runtutan mencatat:** Beranda menampilkan berapa hari berturut-turut kamu mencatat transaksi, dan mengingatkan bila hari ini belum mencatat supaya runtutannya tidak putus.
- **Ekspor jadwal ke kalender HP:** di halaman Kalender, tombol "Simpan jadwal ke kalender HP (.ics)" mengunduh tagihan langganan, transaksi berulang/cicilan, dan utang jatuh tempo 12 bulan ke depan, lengkap dengan pengingat sehari sebelumnya. Buka berkasnya di HP untuk menambahkannya ke Google Calendar atau Kalender iPhone.
- **Rekap tahunan:** ringkasan satu tahun (Laporan → Rekap, atau Saya → Rekap Tahunan): jumlah transaksi dan hari mencatat, uang yang berhasil disisihkan, pemasukan/pengeluaran dibanding tahun lalu, grafik bulan paling boros, 5 kategori terbesar, dan pengeluaran terbesar. Di Desember dan Januari muncul pintasannya di Beranda.
- **Cicilan:** saat membuat transaksi berulang, isi "Berapa kali?" (mis. 12) untuk cicilan. Daftar menampilkan cicilan ke berapa yang sudah lunas, sisa nominal, dan bulan selesai; setelah pembayaran terakhir jadwal berhenti sendiri. Jadwalnya ikut tampil di kalender dan perkiraan saldo.
- **Kalender keuangan:** satu kalender bulanan berisi total masuk/keluar per hari, tagihan langganan, transaksi berulang, dan utang/piutang yang jatuh tempo. Ketuk tanggal untuk melihat rinciannya; daftar "Akan datang bulan ini" menjumlahkan pengeluaran terjadwal.
- **Laporan:** grafik ringkasan bulanan, plus **perbandingan dengan bulan lalu**: pemasukan, pengeluaran, dan tiap kategori diberi tanda naik/turun dalam persen, dan kategori dengan kenaikan terbesar ditonjolkan.
- **Target tabungan:** progres, setoran, dan hitungan setoran per bulan sampai tenggat.
- **Utang & piutang:** catat uang yang dipinjam atau dipinjamkan, lengkap dengan jatuh tempo, tanda "lewat jatuh tempo", total utang/piutang/bersih, dan tombol tandai lunas. Hanya catatan, saldo kartu tidak berubah.
- **Patungan (bagi rata):** catat tagihan yang kamu bayar dulu (misalnya makan bareng). Totalnya tercatat sebagai pengeluaran, dan bagian tiap teman otomatis menjadi piutang. Kamu bisa memilih ikut menanggung bagian atau tidak.
- **Langganan:** Netflix, Spotify, iCloud, dan lainnya, dengan siklus bulanan atau tahunan. Tagihan dicatat otomatis sebagai pengeluaran saat jatuh tempo, email pengingat dikirim 3 hari sebelumnya, dan Beranda menampilkan tagihan minggu ini.
- **Catat kiriman ke pengguna lain:** catat kiriman Rupiah atau crypto ke sesama pengguna Sakuria lewat nomor HP. Saldo dan aset kedua pengguna di Sakuria ikut berpindah, tetapi tidak ada uang sungguhan yang dikirim. Nama penerima disamarkan (misalnya "Budi S.").
- **Ekspor CSV:** sesuai filter aktif, dalam format Excel Indonesia (pemisah `;`, desimal koma).
- **Impor CSV:** unggah transaksi dari file CSV berformat sama dengan ekspor (bisa diisi di Excel). Tanggal 2026-12-31 atau 31/12/2026, jumlah boleh memakai titik ribuan dan koma desimal, dan saldo akun ikut diperbarui. Bila ada satu baris salah, tidak ada yang diimpor dan nomor baris yang salah ditampilkan.
- **Backup harian otomatis:** `php artisan sakuria:backup` (terjadwal tiap hari pukul 02:00 WITA) menyimpan dump database ke `storage/app/private/backups` dan mempertahankan 7 file terbaru. MySQL memakai `mysqldump` (atur `DB_DUMP_BINARY` di `.env`, misalnya `C:/xampp/mysql/bin/mysqldump.exe`). Pulihkan dengan `mysql -u root nama_database < file.sql`.
- **Data contoh untuk demo:** `php artisan db:seed --class=DemoDataSeeder` mengisi ulang akun demo (081234567890 / PIN 123456) dengan 3 bulan transaksi, anggaran (satu sengaja terlampaui), utang-piutang, target tabungan, dan langganan. Tanggalnya mengikuti hari ini, dan data pengguna lain tidak disentuh.
- **Unduh semua data akun (JSON):** profil, akun, kategori, transaksi, transfer, transaksi berulang, dan target tabungan, sesuai hak portabilitas data UU PDP.

**Crypto dan Web3 (Solana)**
- **Aset crypto:** catat jumlah koin (12 koin populer) lewat pilihan berlogo. Nilai Rupiah dihitung dari harga CoinGecko yang di-cache 5 menit, dan untung/rugi dihitung dari modal. Kalau CoinGecko gagal, aplikasi memakai harga terakhir. Aset crypto tidak memengaruhi saldo kartu.
- **Harga pasar dan chart:** daftar koin yang dimiliki dengan logo, grafik mini 7 hari, dan perubahan %. Halaman detail koin punya chart candle/garis 1D–1Y dengan garis Max/Min dan posisi pengguna. Chart koin terpilih juga tampil di form tambah/ubah aset.
- **Pantau wallet Solana (read-only):** saldo SOL, USDC, dan USDT dibaca langsung dari blockchain lewat alamat publik.
- **Masuk dengan wallet:** Phantom, Solflare, dan wallet sejenis bisa ditautkan ke akun untuk masuk lewat tanda tangan pesan (tantangan sekali pakai dari server).
- **Kirim SOL dari wallet (non-custodial):** server menyusun transaksi, wallet pengguna menandatangani dan mengirimnya, lalu server memverifikasi transfernya di blockchain sebelum mencatatnya. Sakuria tidak pernah memegang kunci atau dana. Bawaannya **devnet** (uji coba). Penerima lewat nomor HP harus mengaktifkan "Terima kiriman crypto" di menu Saya.
- **Kirim USDC/USDT (token SPL):** cara kerjanya sama dengan kirim SOL. Bila penerima belum punya akun token, akun itu dibuat dalam transaksi yang sama dan sewanya (±0,002 SOL) dibayar pengirim. Di devnet hanya USDC (mint uji coba Circle, minta di faucet.circle.com); USDT baru tersedia di mainnet.
- **Catatan on-chain (memo):** saat kirim SOL/USDC, catatan bisa ikut ditulis permanen di blockchain lewat Memo Program (opsional, publik). Hanya huruf, angka, dan tanda baca biasa, karena emoji sangat mahal dalam compute unit dan bisa membuat transaksi gagal.
- **Minta bayar (QR Solana Pay):** buat QR berisi jumlah SOL/USDC ke wallet tertaut. Pembayar scan dengan Phantom/Solflare, lalu Sakuria mendeteksi transaksinya lewat *reference* unik dan menandainya lunas setelah saldo penerima terbukti bertambah di blockchain.
- **Riwayat crypto:** tab **Riwayat → Crypto** menggabungkan kiriman crypto antar pengguna dengan keluar/masuk wallet yang dipantau, lengkap dengan ringkasan masuk/keluar per koin per bulan. Transaksi wallet dibaca bertahap dari blockchain, paling sering sekali per 5 menit.

**Akun dan keamanan**
- Daftar dan masuk dengan **nomor HP + PIN 6 digit**. PIN disimpan sebagai hash.
- **Verifikasi email** dan **reset PIN lewat email**. Tautan reset hanya dikirim ke email yang sudah terverifikasi.
- Ganti PIN, ganti email (wajib memasukkan PIN), dan **hapus akun** beserta seluruh datanya.
- Data setiap pengguna terisolasi lewat global scope (`App\Models\Concerns\BelongsToUser`). Membuka data milik orang lain menghasilkan 404.
- Batas percobaan per aksi: login, daftar, lupa PIN, dan lainnya masing-masing punya kuota sendiri.
- **Kunci per nomor HP:** 5 kali PIN salah mengunci akun selama 15 menit, dari IP mana pun, dan pemilik akun mendapat email peringatan.
- **Verifikasi dua langkah (2FA TOTP):** bisa diaktifkan di menu Saya dengan scan QR di Google Authenticator atau aplikasi sejenis. Setelah aktif, setiap masuk (lewat PIN maupun wallet) meminta kode 6 digit yang berganti tiap 30 detik. Kode yang sudah dipakai ditolak, 5 kali salah mengharuskan PIN dimasukkan ulang, dan 8 **kode cadangan** sekali pakai disediakan untuk saat HP hilang (bisa dibuat ulang dengan PIN). Rahasia dan kode cadangan disimpan terenkripsi. Semuanya dihitung di server sendiri, tanpa SMS atau layanan berbayar.
- **Perangkat masuk:** menu Saya menampilkan perangkat yang sedang masuk (browser, sistem, IP, terakhir aktif). Dengan PIN, semua perangkat lain bisa dikeluarkan sekaligus, termasuk yang memakai "Ingat saya".
- **Layar kunci PIN:** setelah 10 menit tidak dipakai, atau saat masuk lewat "Ingat saya", aplikasi meminta PIN lagi.
- **Buka kunci dengan sidik jari / Face ID:** daftarkan sensor perangkat (WebAuthn, termasuk Windows Hello) di Saya → Keamanan dengan konfirmasi PIN, lalu layar kunci bisa dibuka tanpa mengetik PIN. Data biometrik tidak pernah meninggalkan perangkat; server hanya menyimpan kunci publik dan memverifikasi tanda tangan ES256/RS256, origin, challenge sekali pakai, dan penghitung anti-salin. Hanya berjalan lewat HTTPS atau `localhost`.
- Header keamanan (CSP, anti-iframe, HSTS lewat HTTPS).
- Ekspor CSV aman dari *formula injection*.
- **Pemantauan error bawaan:** error dicatat di log harian (`storage/logs/laravel-YYYY-MM-DD.log`) beserta ID pengguna dan nama rute, tanpa URL atau isi form. Bila `ERROR_ALERT_EMAIL` diisi, email peringatan dikirim maksimal sekali per jam untuk setiap error yang sama.

**Tampilan**
- Halaman depan untuk pengunjung, panduan langkah awal untuk pengguna baru, halaman **Kenali Sakuria** (`/panduan`) yang memperkenalkan semua fitur per kelompok dengan tautan langsung, Kebijakan Privasi (UU PDP No. 27/2022), serta Syarat & Ketentuan.
- Mode terang dan gelap, latar motif batik mega mendung, dan ikon SVG.
- **Sembunyikan saldo:** tombol mata di Beranda dan di bar atas setiap halaman mengganti semua nominal Rupiah dengan `Rp ******`, termasuk Riwayat, Akun, Laporan (beserta grafiknya), Kalender, Kekayaan Bersih, dan hasil pencarian. Pilihan diingat browser.
- Menu **Saya** dikelompokkan (Keamanan, Keuangan, Data & Tampilan). Form email, PIN, dan wallet terlipat sampai dibuka, dan otomatis terbuka bila ada error.
- PWA: `manifest.webmanifest` beserta logo koin emas bermotif mega mendung dalam ukuran 180/192/512 dan versi *maskable* untuk Android, dan service worker (`public/sw.js`) yang menampilkan halaman offline. Halaman berisi data keuangan tidak pernah di-cache.
- Halaman error berbahasa Indonesia (403, 404, 419, 429, 500, 503).

## Teknologi

- PHP 8.3+ dan Laravel 13
- MySQL (dipakai di pengembangan) atau SQLite (dipakai saat tes)
- Zona waktu aplikasi **Asia/Makassar (WITA)**: menentukan tanggal "hari ini", batas bulan di laporan dan anggaran, serta jam tugas terjadwal
- Blade + CSS biasa (`public/css/style.css`), tanpa langkah build front-end
- `paragonie/sodium_compat` untuk verifikasi tanda tangan ed25519 (masuk dengan wallet); transaksi Solana (SOL, token SPL, memo) disusun langsung di PHP (`app/Support/Solana.php`), tanpa SDK JavaScript
- `chillerlan/php-qrcode` untuk QR Solana Pay
- PHPUnit untuk tes fitur

## Menjalankan secara lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Atur koneksi database di `.env`. Contoh untuk MySQL:

```env
DB_CONNECTION=mysql
DB_DATABASE=keuangan_pribadi
DB_USERNAME=root
DB_PASSWORD=
```

Bisa juga memakai SQLite, yang menjadi bawaan `.env.example`: biarkan `DB_CONNECTION=sqlite` dan buat file `database/database.sqlite` yang kosong.

Lalu jalankan migrasi dan isi akun demo:

```bash
php artisan migrate --seed
php artisan serve
```

Buka http://localhost:8000. Akun demo: **081234567890**, PIN **123456**.

Email (verifikasi dan reset PIN) secara bawaan hanya ditulis ke `storage/logs/laravel.log` (`MAIL_MAILER=log`). Tautannya bisa disalin dari sana untuk mencoba alurnya.

### Mencoba kirim crypto di devnet

1. Di Phantom: **Settings → Developer Settings → Testnet Mode**, lalu pilih Solana Devnet.
2. Tautkan wallet di menu **Saya**, lalu minta SOL uji coba untuk alamat itu di [faucet.solana.com](https://faucet.solana.com).
3. Buka **Akun → Kirim ke Pengguna → Kirim Crypto dari Wallet**. Saldo devnet tampil di atas form.
4. Untuk USDC devnet, minta token uji coba di [faucet.circle.com](https://faucet.circle.com) (pilih Solana Devnet).
5. Untuk mencoba **Minta Bayar**, buka **Akun → Kirim ke Pengguna → Minta Bayar (QR Solana Pay)**, lalu scan QR-nya dari wallet lain.

Pengaturan di `.env`:

| Variabel | Bawaan | Kegunaan |
|---|---|---|
| `SOLANA_RPC_URL` | RPC publik mainnet | Membaca saldo dan transaksi wallet yang dipantau |
| `SOLANA_SEND_CLUSTER` | `devnet` | Jaringan untuk kirim crypto dan minta bayar. Ganti ke `mainnet` hanya setelah diuji |
| `SOLANA_SEND_RPC_URL` | RPC publik devnet | RPC untuk kirim crypto dan mengecek pembayaran QR |
| `ERROR_ALERT_EMAIL` | kosong | Alamat penerima email peringatan error (kosong = hanya dicatat di log) |
| `LOG_STACK` | `daily` | Log dipecah per hari |

## Tes

```bash
php artisan test
```

Tes memakai SQLite in-memory. Perhatikan bahwa database pengembangan memakai MySQL `utf8mb4_unicode_ci`, yang menganggap semua emoji sama. Pencocokan string khusus seperti emoji di migrasi data sebaiknya dilakukan di PHP, bukan lewat `where` di SQL.

## Persiapan sebelum rilis publik

| Kebutuhan | Keterangan |
|---|---|
| `.env` produksi | `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=error`, `SESSION_ENCRYPT=true`, `APP_URL` dengan HTTPS |
| Pengiriman email | Isi `MAIL_*` dengan layanan SMTP (misalnya Brevo) agar verifikasi email dan reset PIN benar-benar terkirim |
| Cron scheduler | `* * * * * php artisan schedule:run` agar transaksi berulang (`sakuria:recurring`, pukul 00:10) serta tagihan dan pengingat langganan (`sakuria:subscriptions`, pukul 07:00) berjalan |
| Koneksi keluar | Server harus bisa menghubungi `https://api.coingecko.com` (harga dan chart) serta RPC Solana |
| RPC Solana sendiri | RPC publik dibatasi ketat. Untuk banyak pengguna, isi `SOLANA_RPC_URL` dan `SOLANA_SEND_RPC_URL` dengan RPC berbayar (misalnya Helius atau QuickNode) |
| Kirim crypto di mainnet | Uji dulu di devnet dengan wallet sungguhan. Mengirim aset nyata untuk orang lain bisa menyentuh aturan OJK/Bappebti, jadi pastikan Sakuria tetap non-custodial |
| Batas CoinGecko | Versi gratis cepat kena batas permintaan. Data sudah di-cache, tetapi untuk banyak pengguna sebaiknya pakai API key CoinGecko |
| Batas unggah PHP | `upload_max_filesize = 6M` dan `post_max_size = 8M` untuk foto struk (maks. 5 MB) |
| Penyimpanan | Folder `storage/app/private` (foto struk) harus persisten dan ikut dicadangkan |
| Cadangan | Backup database secara berkala |
| Pemantauan error | Isi `ERROR_ALERT_EMAIL` dan pastikan `MAIL_*` sudah benar agar error di produksi langsung diketahui |
| Halaman legal | Isi `CONTACT_EMAIL` di `.env`, lalu tinjau isi Kebijakan Privasi dan Syarat & Ketentuan |

## Struktur singkat

```
app/Http/Controllers/   Auth, Dashboard, Account, Transaction, Category, Transfer,
                        Budget, Report, RecurringTransaction, SavingsGoal, Subscription,
                        CryptoHolding, UserTransfer, WalletAddress, WalletLogin, SolanaSend,
                        PaymentRequest
app/Models/             Account, Category, Transaction, Transfer, RecurringTransaction,
                        SavingsGoal, Subscription, CryptoHolding, UserTransfer,
                        WalletAddress, WalletMovement, PaymentRequest, User (+ Concerns/BelongsToUser)
app/Support/Solana.php  base58, alamat token (ATA), penyusun transaksi SOL/SPL/memo, dan klien JSON-RPC
resources/views/        Blade per fitur, errors/, layouts/, partials/ (pwa, wallet)
routes/web.php          Rute aplikasi
routes/console.php      Perintah sakuria:recurring, sakuria:subscriptions, dan jadwalnya
public/css/style.css    Seluruh gaya, termasuk motif batik (variabel --batik)
public/icons/           Logo dan ikon PWA; coins/ berisi logo koin
tests/Feature/          Tes fitur
```

## Kredit

Logo koin di `public/icons/coins/` berasal dari [cryptocurrency-icons](https://github.com/spothq/cryptocurrency-icons) (CC0-1.0). Data harga dari [CoinGecko](https://www.coingecko.com).
