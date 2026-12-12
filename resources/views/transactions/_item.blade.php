{{-- Satu baris transaksi; ketuk untuk mengubah --}}
<a href="{{ route('transactions.edit', $trx) }}" class="list-item"
   aria-label="{{ $trx->category->name }}, {{ $trx->type === 'income' ? 'pemasukan' : 'pengeluaran' }} Rp {{ number_format($trx->amount, 0, ',', '.') }}, {{ $trx->transaction_date->translatedFormat('d F Y') }}. Ketuk untuk mengubah">
    <span class="cat-icon {{ $trx->type }}" aria-hidden="true"><x-cat-icon :icon="$trx->category->icon" :label="$trx->category->name" /></span>
    <span class="list-body">
        <span class="list-title">{{ $trx->description ?: $trx->category->name }}</span>
        <span class="list-sub">
            {{ $trx->description ? $trx->category->name . ' · ' : '' }}{{ $trx->account->name }}@if (!empty($showDate)) · {{ $trx->transaction_date->translatedFormat('d M') }}@endif
        </span>
    </span>
    <span class="amount money is-{{ $trx->type }}">
        {{ $trx->type === 'income' ? '+' : '-' }}Rp {{ number_format($trx->amount, 0, ',', '.') }}
    </span>
</a>
