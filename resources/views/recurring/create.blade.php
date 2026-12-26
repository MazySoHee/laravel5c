@extends('layouts.app')

@section('title', 'Tambah Transaksi Berulang')
@section('back', route('recurring.index'))

@section('content')
@php $type = old('type', 'expense'); @endphp
<form action="{{ route('recurring.store') }}" method="POST" class="panel form-card">
    @csrf
    <div class="field">
        <span class="label" id="type-label">Tipe</span>
        <div class="segmented" role="radiogroup" aria-labelledby="type-label">
            <input type="radio" name="type" id="type_expense" value="expense" @checked($type === 'expense')>
            <label for="type_expense" class="is-expense"><x-icon name="arrow-down-circle" size="18" /> Pengeluaran</label>
            <input type="radio" name="type" id="type_income" value="income" @checked($type === 'income')>
            <label for="type_income" class="is-income"><x-icon name="arrow-up-circle" size="18" /> Pemasukan</label>
        </div>
    </div>

    <div class="field">
        <label class="label" for="amount">Jumlah (Rp)</label>
        <input class="input @error('amount') is-invalid @enderror" type="number" name="amount" id="amount" inputmode="decimal"
               step="0.01" min="0.01" required value="{{ old('amount') }}" @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
        @error('amount') <div class="error-text" id="amount-error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="description">Nama <span class="label-opt">(opsional)</span></label>
        <input class="input" type="text" name="description" id="description" maxlength="500" placeholder="Contoh: Bayar kos" value="{{ old('description') }}">
    </div>

    <div class="field">
        <label class="label" for="account_id">Akun</label>
        <select class="input @error('account_id') is-invalid @enderror" name="account_id" id="account_id" required>
            @foreach ($accounts as $account)
                <option value="{{ $account->id }}" @selected((string) old('account_id') === (string) $account->id)>{{ $account->name }}</option>
            @endforeach
        </select>
        @error('account_id') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="category_id">Kategori</label>
        <select class="input @error('category_id') is-invalid @enderror" name="category_id" id="category_id" required>
            @foreach (['expense' => 'Pengeluaran', 'income' => 'Pemasukan'] as $t => $label)
                <optgroup label="{{ $label }}">
                    @foreach ($categories[$t] ?? [] as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        @error('category_id') <div class="error-text">Pilih kategori yang tipenya sama dengan tipe transaksi.</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="day_of_month">Dicatat setiap tanggal</label>
        <select class="input @error('day_of_month') is-invalid @enderror" name="day_of_month" id="day_of_month" required>
            @for ($d = 1; $d <= 28; $d++)
                <option value="{{ $d }}" @selected((int) old('day_of_month', min(28, now()->day)) === $d)>{{ $d }}</option>
            @endfor
        </select>
        @error('day_of_month') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="installments">Berapa kali? <span class="label-opt">(isi untuk cicilan, kosongkan bila tanpa batas)</span></label>
        <input class="input @error('installments') is-invalid @enderror" type="number" name="installments" id="installments"
               min="1" max="360" inputmode="numeric" placeholder="mis. 12" value="{{ old('installments') }}"
               aria-describedby="installments-hint" @error('installments') aria-invalid="true" @enderror>
        <p class="hint" id="installments-hint">Setelah pembayaran terakhir, jadwal berhenti sendiri.</p>
        @error('installments') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <button type="submit" class="btn btn-block">Simpan</button>
</form>
@endsection
