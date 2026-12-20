@props(['coin', 'size' => 36])
{{-- Logo koin (dekoratif: nama koin selalu tertulis di sebelahnya). Tanpa file logo: huruf awal simbol. --}}
@if (is_file(public_path("icons/coins/{$coin}.svg")))
    <img src="{{ asset("icons/coins/{$coin}.svg") }}" alt="" width="{{ $size }}" height="{{ $size }}" class="coin-logo" loading="lazy">
@else
    <span class="coin-logo coin-logo-fallback" style="width: {{ $size }}px; height: {{ $size }}px" aria-hidden="true">{{ substr(\App\Models\CryptoHolding::COINS[$coin][0] ?? $coin, 0, 1) }}</span>
@endif
