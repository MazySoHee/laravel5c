@props(['icon' => null, 'label' => '', 'size' => 20])
{{-- Ikon kategori: SVG dari daftar ikon, atau huruf awal nama kategori --}}
@if ($icon && array_key_exists($icon, \App\Models\Category::ICONS))
    <x-icon :name="$icon" :size="$size" />
@else
    {{ mb_strtoupper(mb_substr($label, 0, 1)) }}
@endif
