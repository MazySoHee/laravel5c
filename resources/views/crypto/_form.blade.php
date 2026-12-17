<fieldset class="field" style="border: 0; padding: 0; margin: 0 0 16px" @error('coin') aria-describedby="coin-error" @enderror>
    <legend class="label">Koin</legend>
    @php $picked = old('coin', $holding?->coin ?? 'bitcoin'); @endphp
    <div class="chips-wrap coin-choices">
        @foreach (\App\Models\CryptoHolding::COINS as $id => [$symbol, $name])
            <input type="radio" name="coin" id="coin_{{ $id }}" value="{{ $id }}" data-symbol="{{ $symbol }}" data-name="{{ $name }}" @checked($picked === $id) required>
            <label for="coin_{{ $id }}" class="choice" title="{{ $name }}">
                <x-coin-logo :coin="$id" size="24" />
                <span>{{ $symbol }}@if (strcasecmp($symbol, $name) !== 0) <small>{{ $name }}</small>@endif</span>
            </label>
        @endforeach
    </div>
    @error('coin') <div class="error-text" id="coin-error">{{ $message }}</div> @enderror
</fieldset>

{{-- Chart koin yang sedang dipilih; berganti saat koin lain ditekan --}}
@php
    $idr = \App\Models\CryptoHolding::prices()['idr'];
    [$pickedSymbol, $pickedName] = \App\Models\CryptoHolding::COINS[$picked] ?? \App\Models\CryptoHolding::COINS['bitcoin'];
@endphp
<section class="coin-preview" aria-label="Chart koin yang dipilih" aria-live="polite">
    <div class="list-sub coin-preview-name">Harga {{ $pickedName }} ({{ $pickedSymbol }})</div>
    @include('crypto._chart', ['coin' => $picked, 'symbol' => $pickedSymbol, 'price' => $idr[$picked] ?? null])
</section>
<script>
(function () {
    var preview = document.querySelector('.coin-preview'), card = preview.querySelector('.coin-chart-card'), prices = @json($idr);
    document.querySelectorAll('input[name="coin"]').forEach(function (r) {
        r.addEventListener('change', function () {
            preview.querySelector('.coin-preview-name').textContent = 'Harga ' + r.dataset.name + ' (' + r.dataset.symbol + ')';
            card.chart.setCoin(r.value, r.dataset.symbol, prices[r.value]);
        });
    });
})();
</script>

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
