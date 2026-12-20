@extends('layouts.app')

@section('title', 'Kenali Sakuria')
@section('back', route('profile'))

@section('content')
<p class="hint">Semua yang bisa kamu lakukan di Sakuria. Ketuk salah satu untuk langsung mencobanya.</p>

@foreach ([
    'Mencatat keuangan' => [
        [route('accounts.index'), 'wallet', 'Kartu & saldo', 'Uang tunai, rekening bank, dan e-wallet. Saldo berubah otomatis di setiap transaksi.'],
        [route('transactions.create'), 'plus', 'Catat transaksi', 'Pemasukan atau pengeluaran per kategori, bisa dengan foto struk.'],
        [route('transactions.index'), 'list', 'Riwayat & pencarian', 'Filter per bulan, kartu, dan kategori, lalu unduh sebagai CSV.'],
        [route('transfers.index'), 'repeat', 'Transfer antar kartu', 'Misalnya tarik tunai dari rekening ke dompet.'],
        [route('recurring.index'), 'arrow-down-circle', 'Transaksi berulang', 'Gaji atau uang kos dicatat otomatis setiap bulan.'],
        [route('transactions.import'), 'download', 'Impor dari CSV', 'Pindahkan catatan lama dari Excel sekaligus.'],
    ],
    'Merencanakan' => [
        [route('budgets.index'), 'target', 'Anggaran bulanan', 'Batas per kategori, dengan peringatan saat hampir habis.'],
        [route('reports.index'), 'bar-chart', 'Laporan', 'Grafik bulanan dan perbandingan dengan bulan lalu.'],
        [route('goals.index'), 'landmark', 'Target tabungan', 'Pantau progres dan berapa yang perlu disisihkan tiap bulan.'],
        [route('subscriptions.index'), 'repeat', 'Langganan', 'Netflix, Spotify, dan lainnya, dengan pengingat sebelum ditagih.'],
    ],
    'Bersama teman' => [
        [route('split-bills.create'), 'utensils', 'Patungan', 'Bagi rata tagihan makan bareng; bagian teman jadi piutang.'],
        [route('debts.index'), 'banknote', 'Utang & piutang', 'Catat siapa pinjam berapa dan kapan jatuh tempo.'],
        [route('user-transfers.index'), 'arrow-left-right', 'Kirim ke pengguna lain', 'Catat kiriman ke sesama pengguna Sakuria lewat nomor HP.'],
    ],
    'Crypto & Solana' => [
        [route('crypto.index'), 'trending-up', 'Aset crypto', 'Nilai Rupiah dengan harga live, chart koin, dan pantau wallet.'],
        [route('solana-send.create'), 'wallet', 'Kirim SOL/USDC', 'Dari wallet Phantom milikmu; Sakuria tidak pernah memegang kunci.'],
        [route('payment-requests.index'), 'arrow-up-circle', 'Minta bayar (QR)', 'Buat QR Solana Pay; pembayaran terdeteksi otomatis.'],
    ],
    'Keamanan akun' => [
        [route('profile').'#2fa', 'shield', 'Verifikasi dua langkah', 'Kode dari aplikasi authenticator setiap masuk.'],
        [route('devices.index'), 'smartphone', 'Perangkat masuk', 'Lihat dan keluarkan perangkat lain dari akunmu.'],
        [route('account.export'), 'download', 'Unduh semua data', 'Seluruh datamu dalam satu file JSON.'],
    ],
] as $group => $items)
    <div class="section-head"><h2 class="section-title">{{ $group }}</h2></div>
    <ul class="panel list">
        @foreach ($items as [$url, $icon, $title, $sub])
            <li>
                <a href="{{ $url }}" class="list-item">
                    <span class="cat-icon" aria-hidden="true"><x-icon :name="$icon" /></span>
                    <span class="list-body"><span class="list-title">{{ $title }}</span><span class="list-sub">{{ $sub }}</span></span>
                    <x-icon name="chevron-right" size="18" />
                </a>
            </li>
        @endforeach
    </ul>
@endforeach
@endsection
