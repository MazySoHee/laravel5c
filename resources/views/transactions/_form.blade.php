@php
    $currentType = old('type', $transaction?->type ?? (request('type') === 'income' ? 'income' : 'expense'));
    // Akun terpilih: isian lama, akun transaksi, atau akun pertama
    $currentAccount = (string) old('account_id', $transaction?->account_id ?? $accounts->first()?->id);
    $currentCategory = (string) old('category_id', $transaction?->category_id);
@endphp

<div class="sheet-bar">
    <a href="{{ $closeUrl }}" class="round-btn" aria-label="Tutup tanpa menyimpan"><x-icon name="x" size="20" /></a>
    <div class="pill-toggle" role="radiogroup" aria-label="Tipe transaksi">
        <input type="radio" name="type" id="type_expense" value="expense" @checked($currentType === 'expense')>
        <label for="type_expense" class="is-expense"><x-icon name="arrow-down-circle" size="16" /> Keluar</label>

        <input type="radio" name="type" id="type_income" value="income" @checked($currentType === 'income')>
        <label for="type_income" class="is-income"><x-icon name="arrow-up-circle" size="16" /> Masuk</label>
    </div>
    <button type="submit" class="round-btn is-primary" aria-label="{{ $submitLabel }}"><x-icon name="check" size="20" /></button>
</div>

@if ($errors->any())
    <div class="alert alert-error" role="alert">
        <x-icon name="alert-circle" size="20" />
        <div>
            <strong>Periksa kembali isian Anda:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif

<div class="big-amount">
    <span aria-hidden="true">Rp</span>
    <label for="amount" class="sr-only">Jumlah (Rupiah)</label>
    <input type="number" name="amount" id="amount" inputmode="decimal" step="0.01" min="0.01" placeholder="0" required
           value="{{ old('amount', $transaction ? (float) $transaction->amount : '') }}" @unless ($transaction) autofocus @endunless
           @error('amount') aria-invalid="true" @enderror>
</div>

<label for="description" class="sr-only">Catatan (opsional)</label>
<input class="input note-input" type="text" name="description" id="description" maxlength="500"
       placeholder="Catatan, misal: makan siang #LiburanBali" value="{{ old('description', $transaction?->description) }}"
       @unless ($transaction) aria-describedby="guess-hint" @endunless>
@unless ($transaction)
    <p class="hint" id="guess-hint" aria-live="polite" hidden>Kategori dan akun dipilih dari transaksi serupa. Ubah bila perlu.</p>
@endunless

<fieldset class="sheet-group">
    <legend>Akun</legend>
    @if ($accounts->isEmpty())
        <a href="{{ route('accounts.create') }}" class="choice choice-new">+ Buat akun dulu</a>
    @endif
    <div class="chips-wrap">
        @foreach ($accounts as $account)
            <input type="radio" name="account_id" id="acc_{{ $account->id }}" value="{{ $account->id }}"
                   @checked($currentAccount === (string) $account->id) required>
            <label for="acc_{{ $account->id }}" class="choice">
                <span class="dot" style="{{ $account->cardStyle() }}" aria-hidden="true"></span>
                {{ $account->name }} <small>Rp {{ number_format($account->balance, 0, ',', '.') }}</small>
            </label>
        @endforeach
    </div>
</fieldset>

<fieldset class="sheet-group">
    <legend>Kategori</legend>
    <div class="chips-wrap">
        @foreach ($categories as $category)
            <input type="radio" name="category_id" id="cat_{{ $category->id }}" value="{{ $category->id }}"
                   @checked($currentCategory === (string) $category->id) required>
            <label for="cat_{{ $category->id }}" class="choice cat-choice" data-type="{{ $category->type }}">
                <span aria-hidden="true"><x-cat-icon :icon="$category->icon" :label="$category->name" :size="16" /></span> {{ $category->name }}
            </label>
        @endforeach
        <a href="{{ route('categories.create', ['type' => $currentType]) }}" class="choice choice-new">+ Kategori</a>
    </div>
</fieldset>

<div class="date-pill">
    <label for="transaction_date" class="label" style="margin:0">Tanggal</label>
    <input class="input @error('transaction_date') is-invalid @enderror" type="date" name="transaction_date" id="transaction_date"
           value="{{ old('transaction_date', $transaction?->transaction_date?->format('Y-m-d') ?? now()->format('Y-m-d')) }}" required>
</div>

<div class="field receipt-field">
    <label class="label" for="receipt">Foto struk <span class="label-opt">(opsional, maks. 5 MB)</span></label>
    @if ($transaction?->receipt_path)
        <a href="{{ route('transactions.receipt', $transaction) }}" target="_blank" rel="noopener" class="receipt-thumb">
            <img src="{{ route('transactions.receipt', $transaction) }}" alt="Foto struk transaksi ini" loading="lazy">
        </a>
        <label class="check"><input type="checkbox" name="remove_receipt" value="1"> Hapus foto struk</label>
    @endif
    <input class="input @error('receipt') is-invalid @enderror" type="file" name="receipt" id="receipt" accept="image/jpeg,image/png,image/webp"
           @error('receipt') aria-invalid="true" aria-describedby="receipt-error" @enderror>
    @error('receipt') <div class="error-text" id="receipt-error">{{ $message }}</div> @enderror
</div>

@unless ($transaction)
    <label class="check" style="margin: 16px 0 0">
        <input type="checkbox" name="save_favorite" value="1" @checked(old('save_favorite'))>
        <span>Simpan sebagai favorit (catat ulang sekali ketuk dari Beranda)</span>
    </label>
@endunless

<button type="submit" class="btn btn-block" style="margin-top: 24px;">{{ $submitLabel }}</button>

{{-- Ganti tipe: lepas pilihan kategori yang kini tersembunyi --}}
<script>
    document.querySelectorAll('input[name="type"]').forEach(function (el) {
        el.addEventListener('change', function () {
            var picked = document.querySelector('input[name="category_id"]:checked');
            if (picked && document.querySelector('label[for="' + picked.id + '"]').dataset.type !== el.value) picked.checked = false;
        });
    });
</script>

@unless ($transaction)
{{-- Tebak kategori & akun dari keterangan, selama pengguna belum memilihnya sendiri --}}
<script>
    (function () {
        var input = document.getElementById('description'), hint = document.getElementById('guess-hint');
        var touched = { category_id: !!document.querySelector('input[name="category_id"]:checked'), account_id: false };
        ['category_id', 'account_id'].forEach(function (name) {
            document.querySelectorAll('input[name="' + name + '"]').forEach(function (el) {
                el.addEventListener('click', function () { touched[name] = true; });
            });
        });
        var timer, last = '';
        function guess() {
            var text = input.value.trim(), type = (document.querySelector('input[name="type"]:checked') || {}).value;
            if (text.length < 2 || !type || text + type === last || (touched.category_id && touched.account_id)) return;
            last = text + type;
            fetch('{{ route('transactions.guess') }}?' + new URLSearchParams({ type: type, description: text }), { headers: { Accept: 'application/json' } })
                .then(function (res) { return res.ok ? res.json() : {}; })
                .then(function (g) {
                    var picked = false;
                    ['category_id', 'account_id'].forEach(function (name) {
                        var el = g[name] && document.querySelector('input[name="' + name + '"][value="' + g[name] + '"]');
                        if (el && !touched[name]) { el.checked = true; picked = true; }
                    });
                    hint.hidden = !picked;
                })
                .catch(function () {}); // tebakan hanya bantuan; gagal = pilih manual
        }
        input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(guess, 400); });
        input.addEventListener('change', guess);
    })();
</script>
@endunless
