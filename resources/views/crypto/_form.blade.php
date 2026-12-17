<div class="field">
    <label class="label" for="coin">Koin</label>
    <select class="input @error('coin') is-invalid @enderror" name="coin" id="coin" required
            @error('coin') aria-invalid="true" aria-describedby="coin-error" @enderror>
        @foreach (\App\Models\CryptoHolding::COINS as $id => [$symbol, $name])
            <option value="{{ $id }}" @selected(old('coin', $holding?->coin) === $id)>{{ $name }} ({{ $symbol }})</option>
        @endforeach
    </select>
    @error('coin') <div class="error-text" id="coin-error">{{ $message }}</div> @enderror
</div>

<div class="field">
    <label class="label" for="quantity">Jumlah koin</label>
    <input class="input @error('quantity') is-invalid @enderror" type="number" name="quantity" id="quantity" inputmode="decimal"
           step="any" min="0" required placeholder="0.005" value="{{ old('quantity', $holding ? rtrim(rtrim($holding->quantity, '0'), '.') : '') }}"
           @error('quantity') aria-invalid="true" aria-describedby="quantity-error" @enderror>
    @error('quantity') <div class="error-text" id="quantity-error">{{ $message }}</div> @enderror
</div>

<div class="field">
    <label class="label" for="cost_basis">Total modal (Rp) <span class="label-opt">(opsional)</span></label>
    <input class="input @error('cost_basis') is-invalid @enderror" type="number" name="cost_basis" id="cost_basis" inputmode="decimal"
           step="1" min="0" placeholder="5000000" aria-describedby="cost-hint" value="{{ old('cost_basis', $holding?->cost_basis !== null ? (float) $holding->cost_basis : '') }}"
           @error('cost_basis') aria-invalid="true" @enderror>
    <div class="list-sub" id="cost-hint">Uang yang kamu keluarkan untuk membeli koin ini, untuk menghitung untung/rugi.</div>
    @error('cost_basis') <div class="error-text" id="cost_basis-error">{{ $message }}</div> @enderror
</div>

<div class="field">
    <label class="label" for="note">Disimpan di <span class="label-opt">(opsional)</span></label>
    <input class="input" type="text" name="note" id="note" maxlength="100" placeholder="Contoh: Indodax" value="{{ old('note', $holding?->note) }}">
</div>

<p class="hint">Aset crypto hanya catatan nilai. Saldo kartu tidak berubah.</p>
<button type="submit" class="btn btn-block">{{ $submitLabel }}</button>
