@php $cycle = old('cycle', $item?->cycle ?? 'monthly'); @endphp
<div class="field">
    <label class="label" for="name">Nama langganan</label>
    <input class="input @error('name') is-invalid @enderror" type="text" name="name" id="name" maxlength="100" required
           placeholder="Contoh: Netflix" value="{{ old('name', $item?->name) }}"
           @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
    @error('name') <div class="error-text" id="name-error">{{ $message }}</div> @enderror
</div>

<div class="field">
    <label class="label" for="amount">Harga (Rp)</label>
    <input class="input @error('amount') is-invalid @enderror" type="number" name="amount" id="amount" inputmode="decimal"
           step="0.01" min="0.01" required placeholder="54000" value="{{ old('amount', $item ? (float) $item->amount : '') }}"
           @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
    @error('amount') <div class="error-text" id="amount-error">{{ $message }}</div> @enderror
</div>

<div class="field">
    <span class="label" id="cycle-label">Ditagih</span>
    <div class="segmented" role="radiogroup" aria-labelledby="cycle-label">
        @foreach (\App\Models\Subscription::CYCLES as $value => $label)
            <input type="radio" name="cycle" id="cycle_{{ $value }}" value="{{ $value }}" @checked($cycle === $value)>
            <label for="cycle_{{ $value }}">{{ $label }}</label>
        @endforeach
    </div>
</div>

<div class="field">
    <label class="label" for="next_billing_on">Tanggal tagihan berikutnya</label>
    <input class="input @error('next_billing_on') is-invalid @enderror" type="date" name="next_billing_on" id="next_billing_on" required
           min="{{ today()->format('Y-m-d') }}" value="{{ old('next_billing_on', $item?->next_billing_on->format('Y-m-d')) }}"
           @error('next_billing_on') aria-invalid="true" aria-describedby="next_billing_on-error" @enderror>
    @error('next_billing_on') <div class="error-text" id="next_billing_on-error">{{ $message }}</div> @enderror
</div>

<div class="field">
    <label class="label" for="account_id">Dibayar dari</label>
    <select class="input @error('account_id') is-invalid @enderror" name="account_id" id="account_id" required>
        @foreach ($accounts as $account)
            <option value="{{ $account->id }}" @selected((string) old('account_id', $item?->account_id) === (string) $account->id)>{{ $account->name }}</option>
        @endforeach
    </select>
    @error('account_id') <div class="error-text">{{ $message }}</div> @enderror
</div>

<div class="field">
    <label class="label" for="category_id">Kategori</label>
    <select class="input @error('category_id') is-invalid @enderror" name="category_id" id="category_id" required>
        @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected((string) old('category_id', $item?->category_id) === (string) $category->id)>{{ $category->name }}</option>
        @endforeach
    </select>
    @error('category_id') <div class="error-text">{{ $message }}</div> @enderror
</div>

<p class="hint">Saat jatuh tempo, harga langganan otomatis dicatat sebagai pengeluaran dari akun di atas.
    Pengingat dikirim ke emailmu {{ \App\Models\Subscription::REMIND_DAYS }} hari sebelumnya.</p>
<button type="submit" class="btn btn-block">{{ $submitLabel }}</button>
