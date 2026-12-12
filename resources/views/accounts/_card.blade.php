{{-- Kartu dompet satu akun; $link = false untuk tampilan tanpa tautan --}}
@php $tag = ($link ?? true) ? 'a' : 'div'; @endphp
<{{ $tag }} @if ($tag === 'a') href="{{ route('accounts.show', $account) }}" @endif class="wcard" style="{{ $account->cardStyle() }}"
   @if ($tag === 'a') aria-label="Kartu {{ $account->name }}, saldo Rp {{ number_format($account->balance, 0, ',', '.') }}" @endif>
    @php $balanceText = ($account->balance < 0 ? '-' : '') . 'Rp ' . number_format(abs($account->balance), 0, ',', '.'); @endphp
    <span class="wcard-top">
        <span class="wcard-name">{{ $account->name }}</span>
        {{-- Saldo ringkas untuk kartu yang tertumpuk (bagian bawahnya tertutup kartu depan) --}}
        <span class="wcard-peek money">{{ $balanceText }}</span>
        <span class="wcard-type">{{ \App\Models\Account::TYPE_LABELS[$account->type] ?? $account->type }}</span>
    </span>
    <span class="wcard-balance money">{{ $balanceText }}</span>
    <span class="wcard-foot">Sakuria · {{ \App\Models\Account::COLORS[$account->color][0] ?? '' }}</span>
</{{ $tag }}>
