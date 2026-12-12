@extends('layouts.app')

@section('title', 'Transaksi Berulang')
@section('back', route('profile'))

@section('content')
<p class="page-sub" style="margin-bottom: 12px">Gaji, kos, cicilan, atau langganan dicatat otomatis setiap bulan pada tanggalnya.</p>

<section class="panel">
    @if ($items->isEmpty())
        <div class="empty">
            <span class="empty-icon"><x-icon name="repeat" size="26" /></span>
            <span>Belum ada transaksi berulang.</span>
        </div>
    @else
        <ul class="list">
            @foreach ($items as $item)
                <li class="list-item">
                    <span class="cat-icon {{ $item->type }}" aria-hidden="true"><x-icon name="repeat" /></span>
                    <span class="list-body">
                        <span class="list-title">{{ $item->description ?: $item->category->name }}</span>
                        <span class="list-sub">Tiap tgl {{ $item->day_of_month }} · {{ $item->account->name }} · berikutnya {{ $item->next_run_on->translatedFormat('j M Y') }}</span>
                    </span>
                    <span class="amount {{ $item->type === 'income' ? 'is-income' : 'is-expense' }}">
                        {{ $item->type === 'income' ? '+' : '-' }}Rp {{ number_format($item->amount, 0, ',', '.') }}
                    </span>
                    <form action="{{ route('recurring.destroy', $item) }}" method="POST"
                          onsubmit="return confirm('Hentikan transaksi berulang ini? Transaksi yang sudah tercatat tetap ada.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="icon-btn is-danger" aria-label="Hentikan {{ $item->description ?: $item->category->name }}"><x-icon name="trash" size="18" /></button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
</section>

<a href="{{ route('recurring.create') }}" class="btn btn-block" style="margin-top: 16px"><x-icon name="plus" size="18" /> Tambah Transaksi Berulang</a>
@endsection
