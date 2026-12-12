@php
    $currentType = old('type', $category?->type ?? (request('type') === 'income' ? 'income' : 'expense'));
    $currentIcon = old('icon', $category?->icon ?? '');
@endphp

<div class="field">
    <span class="label" id="type-label">Tipe</span>
    <div class="segmented" role="radiogroup" aria-labelledby="type-label">
        <input type="radio" name="type" id="type_expense" value="expense" @checked($currentType === 'expense')>
        <label for="type_expense" class="is-expense"><x-icon name="arrow-down-circle" size="18" /> Pengeluaran</label>

        <input type="radio" name="type" id="type_income" value="income" @checked($currentType === 'income')>
        <label for="type_income" class="is-income"><x-icon name="arrow-up-circle" size="18" /> Pemasukan</label>
    </div>
    @error('type') <div class="error-text">{{ $message }}</div> @enderror
</div>

<div class="field">
    <label class="label" for="name">Nama Kategori</label>
    <input class="input @error('name') is-invalid @enderror" type="text" name="name" id="name" maxlength="50" required
           placeholder="Contoh: Belanja, Pulsa, Bonus" value="{{ old('name', $category?->name) }}"
           @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
    @error('name') <div class="error-text" id="name-error">{{ $message }}</div> @enderror
</div>

<fieldset class="field emoji-field">
    <legend class="label">Ikon <span class="label-opt">(opsional)</span></legend>
    <div class="emoji-grid">
        <input type="radio" name="icon" id="icon_none" value="" @checked($currentIcon === '')>
        <label for="icon_none" title="Tanpa ikon"><span class="sr-only">Tanpa ikon</span>–</label>
        @foreach (\App\Models\Category::ICONS as $icon => $iconLabel)
            <input type="radio" name="icon" id="icon_{{ $icon }}" value="{{ $icon }}" @checked($currentIcon === $icon)>
            <label for="icon_{{ $icon }}" title="{{ $iconLabel }}"><x-icon :name="$icon" /><span class="sr-only">{{ $iconLabel }}</span></label>
        @endforeach
    </div>
</fieldset>

<div class="field" id="budget-field" @if ($currentType !== 'expense') hidden @endif>
    <label class="label" for="monthly_budget">Anggaran per Bulan <span class="label-opt">(opsional)</span></label>
    <div class="input-group">
        <span class="prefix" aria-hidden="true">Rp</span>
        <input class="input @error('monthly_budget') is-invalid @enderror" type="number" name="monthly_budget" id="monthly_budget"
               step="1" min="1" placeholder="Tanpa batas" value="{{ old('monthly_budget', $category?->monthly_budget ? (int) $category->monthly_budget : '') }}"
               aria-describedby="budget-hint @error('monthly_budget') budget-error @enderror"
               @error('monthly_budget') aria-invalid="true" @enderror>
    </div>
    <div class="hint" id="budget-hint">Anda diberi peringatan jika pengeluaran kategori ini mendekati atau melewati batas.</div>
    @error('monthly_budget') <div class="error-text" id="budget-error">{{ $message }}</div> @enderror
</div>

<button type="submit" class="btn btn-block">{{ $submitLabel }}</button>

{{-- Kolom anggaran hanya untuk pengeluaran --}}
<script>
    document.querySelectorAll('input[name="type"]').forEach(function (el) {
        el.addEventListener('change', function () {
            document.getElementById('budget-field').hidden = el.value !== 'expense';
        });
    });
</script>
