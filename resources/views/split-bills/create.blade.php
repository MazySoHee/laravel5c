@extends('layouts.app')

@section('title', 'Patungan')
@section('back', route('debts.index'))

@section('content')
<p class="page-sub" style="margin-bottom: 12px">Kamu yang bayar dulu? Catat totalnya, lalu bagian tiap teman otomatis jadi piutang.</p>

<form action="{{ route('split-bills.store') }}" method="POST" class="panel form-card">
    @csrf
    <div class="field">
        <label class="label" for="description">Keterangan</label>
        <input class="input @error('description') is-invalid @enderror" type="text" name="description" id="description" maxlength="500"
               placeholder="Contoh: Makan bareng di warung" value="{{ old('description') }}" required>
        @error('description') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="amount">Total tagihan (Rp)</label>
        <input class="input @error('amount') is-invalid @enderror" type="number" name="amount" id="amount" inputmode="decimal"
               step="1" min="1" placeholder="200000" value="{{ old('amount') }}" required
               @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
        @error('amount') <div class="error-text" id="amount-error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="people">Nama teman</label>
        <textarea class="input @error('people') is-invalid @enderror" name="people" id="people" rows="3" maxlength="2000" required
                  placeholder="Budi, Sari, Dimas" aria-describedby="people-hint @error('people') people-error @enderror">{{ old('people') }}</textarea>
        <div class="hint" id="people-hint">Pisahkan dengan koma atau baris baru.</div>
        @error('people') <div class="error-text" id="people-error">{{ $message }}</div> @enderror
    </div>

    <input type="hidden" name="include_me" value="0">
    <label class="check" style="margin-bottom: 14px">
        <input type="checkbox" name="include_me" value="1" @checked(old('include_me', '1') === '1')> Saya ikut menanggung bagian
    </label>

    @if ($accounts->isEmpty())
        <a href="{{ route('accounts.create') }}" class="btn btn-ghost btn-block" style="margin-bottom: 14px">Buat akun dulu</a>
    @endif
    <div class="field">
        <label class="label" for="account_id">Dibayar dari akun</label>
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
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        @error('category_id') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="transaction_date">Tanggal</label>
        <input class="input" type="date" name="transaction_date" id="transaction_date" value="{{ old('transaction_date', now()->format('Y-m-d')) }}" required>
        @error('transaction_date') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <p class="hint">Total penuh tercatat sebagai pengeluaran dari akunmu. Saat teman membayar, tandai piutangnya lunas dan catat uangnya sebagai pemasukan.</p>
    <button type="submit" class="btn btn-block"><x-icon name="check" size="18" /> Bagi Rata</button>
</form>
@endsection
