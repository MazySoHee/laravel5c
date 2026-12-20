@php $currentType = old('type', $debt?->type ?? $type); @endphp
<div class="field">
    <span class="label" id="type-label">Tipe</span>
    <div class="segmented" role="radiogroup" aria-labelledby="type-label">
        <input type="radio" name="type" id="type_payable" value="payable" @checked($currentType === 'payable')>
        <label for="type_payable" class="is-expense"><x-icon name="arrow-down-circle" size="18" /> Saya berutang</label>

        <input type="radio" name="type" id="type_receivable" value="receivable" @checked($currentType === 'receivable')>
        <label for="type_receivable" class="is-income"><x-icon name="arrow-up-circle" size="18" /> Orang berutang</label>
    </div>
    @error('type') <div class="error-text">{{ $message }}</div> @enderror
</div>
@foreach ([
    ['person', 'Nama orang', 'text', 'Contoh: Budi', true],
    ['amount', 'Jumlah (Rp)', 'number', '50000', true],
    ['due_date', 'Jatuh tempo', 'date', '', false],
    ['note', 'Catatan', 'text', 'Contoh: pinjam buat beli buku', false],
] as [$field, $label, $inputType, $placeholder, $required])
    <div class="field">
        <label class="label" for="{{ $field }}">{{ $label }} @unless ($required)<span class="label-opt">(opsional)</span>@endunless</label>
        <input class="input @error($field) is-invalid @enderror" type="{{ $inputType }}" name="{{ $field }}" id="{{ $field }}"
               placeholder="{{ $placeholder }}" @if ($inputType === 'number') inputmode="decimal" step="1" min="1" @endif
               @if ($field === 'person') maxlength="100" @elseif ($field === 'note') maxlength="255" @endif @if ($required) required @endif
               value="{{ old($field, match (true) {
                   ! $debt => '',
                   $field === 'due_date' => $debt->due_date?->format('Y-m-d'),
                   $field === 'amount' => (float) $debt->amount,
                   default => $debt->$field,
               }) }}"
               @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
        @error($field) <div class="error-text" id="{{ $field }}-error">{{ $message }}</div> @enderror
    </div>
@endforeach
<p class="hint">Utang/piutang hanya catatan. Saldo kartu tidak berubah.</p>
<button type="submit" class="btn btn-block">{{ $submitLabel }}</button>
