@extends('layouts.app')

@section('title', 'Kirim ke Pengguna')
@section('back', route('user-transfers.index'))

@section('content')
@php
    $kind = old('kind', request('kind') === 'crypto' ? 'crypto' : 'rupiah');
    $qty = fn ($q) => rtrim(rtrim(number_format((float) $q, 8, ',', '.'), '0'), ',');
@endphp

<form action="{{ route('user-transfers.store') }}" method="POST" class="panel form-card">
    @csrf
    <div class="pill-toggle" role="radiogroup" aria-label="Yang dikirim" style="margin-bottom: 16px">
        <input type="radio" name="kind" id="kind_rupiah" value="rupiah" @checked($kind === 'rupiah')>
        <label for="kind_rupiah"><x-icon name="banknote" size="16" /> Rupiah</label>
        <input type="radio" name="kind" id="kind_crypto" value="crypto" @checked($kind === 'crypto')>
        <label for="kind_crypto"><x-icon name="trending-up" size="16" /> Crypto</label>
    </div>

    <div class="field">
        <label class="label" for="phone">Nomor HP Penerima</label>
        <input class="input @error('phone') is-invalid @enderror" type="tel" name="phone" id="phone" inputmode="numeric"
               placeholder="08xxxxxxxxxx" required value="{{ old('phone') }}" autocomplete="off"
               aria-describedby="phone-hint" @error('phone') aria-invalid="true" @enderror>
        <div class="list-sub" id="phone-hint" aria-live="polite"></div>
        @error('phone') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <div class="field" data-kind="rupiah">
        <label class="label" for="from_account_id">Dari Akun</label>
        <select class="input @error('from_account_id') is-invalid @enderror" name="from_account_id" id="from_account_id">
            <option value="">-- Pilih akun --</option>
            @foreach ($accounts as $account)
                <option value="{{ $account->id }}" @selected((string) old('from_account_id') === (string) $account->id)>
                    {{ $account->name }} (Rp {{ number_format($account->balance, 0, ',', '.') }})
                </option>
            @endforeach
        </select>
        @error('from_account_id') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <div class="field" data-kind="crypto">
        <label class="label" for="crypto_holding_id">Aset Crypto</label>
        <select class="input @error('crypto_holding_id') is-invalid @enderror" name="crypto_holding_id" id="crypto_holding_id">
            <option value="">-- Pilih aset --</option>
            @foreach ($holdings as $h)
                <option value="{{ $h->id }}" @selected((string) old('crypto_holding_id') === (string) $h->id)>
                    {{ $h->coinName() }} ({{ $qty($h->quantity) }} {{ $h->symbol() }}){{ $h->note ? ' · ' . $h->note : '' }}
                </option>
            @endforeach
        </select>
        @if ($holdings->isEmpty())
            <div class="list-sub">Belum ada aset crypto. <a href="{{ route('crypto.create') }}">Tambah dulu</a>.</div>
        @endif
        @error('crypto_holding_id') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="amount">Jumlah <span class="label-opt" id="amount-unit">{{ $kind === 'crypto' ? '(koin)' : '(Rp)' }}</span></label>
        <input class="input @error('amount') is-invalid @enderror" type="number" name="amount" id="amount" inputmode="decimal"
               step="{{ $kind === 'crypto' ? '0.0000000001' : '0.01' }}" min="0" placeholder="0" required value="{{ old('amount') }}"
               @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
        @error('amount') <div class="error-text" id="amount-error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="note">Catatan <span class="label-opt">(opsional)</span></label>
        <input class="input @error('note') is-invalid @enderror" type="text" name="note" id="note" maxlength="100"
               placeholder="Contoh: bayar patungan" value="{{ old('note') }}">
        @error('note') <div class="error-text">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label class="label" for="pin">PIN Kamu</label>
        <input class="input @error('pin') is-invalid @enderror" type="password" name="pin" id="pin" inputmode="numeric"
               autocomplete="current-password" required @error('pin') aria-invalid="true" aria-describedby="pin-error" @enderror>
        @error('pin') <div class="error-text" id="pin-error">{{ $message }}</div> @enderror
    </div>

    <p class="list-sub">Kiriman langsung masuk ke penerima dan tidak bisa dibatalkan. Periksa nama penerima sebelum mengirim.</p>
    <button type="submit" class="btn btn-block"><x-icon name="arrow-left-right" size="18" /> Kirim Sekarang</button>
</form>

<script>
    (function () {
        var amount = document.getElementById('amount'), unit = document.getElementById('amount-unit');
        function showKind() {
            var kind = document.querySelector('input[name="kind"]:checked').value;
            document.querySelectorAll('[data-kind]').forEach(function (el) {
                el.hidden = el.dataset.kind !== kind;
                el.querySelector('select').required = !el.hidden;
            });
            amount.step = kind === 'crypto' ? '0.0000000001' : '0.01';
            unit.textContent = kind === 'crypto' ? '(koin)' : '(Rp)';
        }
        document.querySelectorAll('input[name="kind"]').forEach(function (el) { el.addEventListener('change', showKind); });
        showKind();

        // Tampilkan nama penerima (disamarkan) begitu nomor HP lengkap
        var phone = document.getElementById('phone'), hint = document.getElementById('phone-hint'), last = '';
        function lookup() {
            var v = phone.value.trim();
            if (v === last || !/^08[0-9]{8,11}$/.test(v)) { if (v !== last) hint.textContent = ''; last = v; return; }
            last = v;
            fetch('{{ route('user-transfers.lookup') }}?phone=' + encodeURIComponent(v), { headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (phone.value.trim() === v) hint.textContent = d.name ? 'Penerima: ' + d.name : (d.message || ''); })
                .catch(function () {});
        }
        phone.addEventListener('blur', lookup);
        phone.addEventListener('input', function () { clearTimeout(phone._t); phone._t = setTimeout(lookup, 500); });
        lookup();
    })();
</script>
@endsection
