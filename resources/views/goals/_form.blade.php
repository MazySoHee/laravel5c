@foreach ([
    ['name', 'Nama target', 'text', 'Contoh: Mudik Lebaran', true],
    ['target_amount', 'Jumlah target (Rp)', 'number', '5000000', true],
    ['saved_amount', 'Sudah terkumpul (Rp)', 'number', '0', false],
    ['target_date', 'Tenggat', 'date', '', false],
] as [$field, $label, $type, $placeholder, $required])
    <div class="field">
        <label class="label" for="{{ $field }}">{{ $label }} @unless ($required)<span class="label-opt">(opsional)</span>@endunless</label>
        <input class="input @error($field) is-invalid @enderror" type="{{ $type }}" name="{{ $field }}" id="{{ $field }}"
               placeholder="{{ $placeholder }}" @if ($type === 'number') inputmode="decimal" step="1" min="0" @endif
               @if ($field === 'name') maxlength="100" @endif @if ($required) required @endif
               value="{{ old($field, match (true) {
                   ! $goal => '',
                   $field === 'target_date' => $goal->target_date?->format('Y-m-d'),
                   $type === 'number' => (float) $goal->$field,
                   default => $goal->$field,
               }) }}"
               @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
        @error($field) <div class="error-text" id="{{ $field }}-error">{{ $message }}</div> @enderror
    </div>
@endforeach
<p class="hint">Target tabungan hanya catatan progres. Saldo kartu tidak berubah.</p>
<button type="submit" class="btn btn-block">{{ $submitLabel }}</button>
