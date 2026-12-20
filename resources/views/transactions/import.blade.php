@extends('layouts.app')

@section('title', 'Impor CSV')
@section('back', route('transactions.index'))

@section('content')
@if (session('importErrors'))
    <div class="alert alert-error" role="alert">
        <x-icon name="alert-circle" size="20" />
        <div>
            <strong>Tidak ada yang diimpor. {{ session('importErrorCount') }} baris perlu diperbaiki:</strong>
            <ul>
                @foreach (session('importErrors') as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            @if (session('importErrorCount') > count(session('importErrors')))
                <p>Dan {{ session('importErrorCount') - count(session('importErrors')) }} baris lainnya.</p>
            @endif
        </div>
    </div>
@endif

<form action="{{ route('transactions.import.store') }}" method="POST" enctype="multipart/form-data" class="panel form-card">
    @csrf
    <div class="field">
        <label class="label" for="file">File CSV <span class="label-opt">(maks. 1 MB, {{ \App\Http\Controllers\TransactionImportController::MAX_ROWS }} baris)</span></label>
        <input class="input @error('file') is-invalid @enderror" type="file" name="file" id="file" accept=".csv,text/csv" required
               @error('file') aria-invalid="true" aria-describedby="file-error" @enderror>
        @error('file') <div class="error-text" id="file-error">{{ $message }}</div> @enderror
    </div>
    <button type="submit" class="btn btn-block"><x-icon name="download" size="18" /> Impor</button>
</form>

<section class="panel" style="margin-top: 14px; padding: 16px">
    <h2 class="section-title">Format file</h2>
    <p class="hint">Sama dengan file <strong>Unduh CSV</strong>. Cara termudah: unduh CSV dulu, isi di Excel, lalu simpan sebagai CSV.</p>
    <pre style="overflow-x: auto; font-size: 13px">Tanggal;Tipe;Akun;Kategori;Jumlah;Keterangan
2026-12-01;Pengeluaran;Dompet;Makan &amp; Minum;25000;Nasi goreng
05/12/2026;Pemasukan;Bank;Gaji;3.000.000;Gaji Desember</pre>
    <ul class="hint">
        <li>Tanggal: 2026-12-31 atau 31/12/2026.</li>
        <li>Tipe: Pemasukan atau Pengeluaran.</li>
        <li>Akun dan kategori harus sudah ada dengan nama yang sama.</li>
        <li>Jumlah boleh memakai titik ribuan dan koma desimal (1.500,50).</li>
        <li>Saldo akun ikut diperbarui. Bila ada satu baris salah, tidak ada yang diimpor.</li>
    </ul>
</section>
@endsection
