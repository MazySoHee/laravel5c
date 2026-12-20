@extends('layouts.app')

@section('title', 'Utang & Piutang')
@section('back', route('profile'))

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.'); @endphp
<div class="chips">
    <div class="chip"><span class="chip-label">Utang saya</span><span class="amount is-expense">{{ $rp($payable) }}</span></div>
    <div class="chip"><span class="chip-label">Piutang</span><span class="amount is-income">{{ $rp($receivable) }}</span></div>
    <div class="chip"><span class="chip-label">Bersih</span>@php $net = $receivable - $payable; @endphp<span class="amount {{ $net < 0 ? 'is-expense' : '' }}">{{ $net < 0 ? '-' : '' }}{{ $rp(abs($net)) }}</span></div>
</div>

@if ($debts->isEmpty())
    <section class="panel">
        <div class="empty">
            <span class="empty-icon"><x-icon name="banknote" size="26" /></span>
            <strong>Belum ada catatan</strong>
            <span>Catat uang yang kamu pinjam atau yang dipinjam teman supaya tidak lupa.</span>
        </div>
    </section>
@else
    <ul class="panel list" aria-label="Daftar utang dan piutang">
        @foreach ($debts as $debt)
            @php $isPayable = $debt->type === 'payable'; @endphp
            <li>
                <a href="{{ route('debts.edit', $debt) }}" class="list-item" @if ($debt->paid_at) style="opacity: .6" @endif>
                    <span class="cat-icon {{ $isPayable ? 'expense' : 'income' }}" aria-hidden="true">
                        <x-icon :name="$debt->paid_at ? 'check' : ($isPayable ? 'arrow-down-circle' : 'arrow-up-circle')" />
                    </span>
                    <span class="list-body">
                        <span class="list-title">{{ $isPayable ? 'Utang ke' : 'Piutang dari' }} {{ $debt->person }}</span>
                        <span class="list-sub">
                            @if ($debt->paid_at)
                                Lunas {{ $debt->paid_at->translatedFormat('j M Y') }}
                            @elseif ($debt->isOverdue())
                                <strong class="is-expense">Lewat jatuh tempo {{ $debt->due_date->translatedFormat('j M Y') }}</strong>
                            @elseif ($debt->due_date)
                                Jatuh tempo {{ $debt->due_date->translatedFormat('j M Y') }}
                            @else
                                {{ $debt->note ?: 'Tanpa jatuh tempo' }}
                            @endif
                        </span>
                    </span>
                    <span class="amount {{ $isPayable ? 'is-expense' : 'is-income' }}">{{ $rp($debt->amount) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif

<a href="{{ route('debts.create') }}" class="btn btn-block" style="margin-top: 16px"><x-icon name="plus" size="18" /> Catat Utang/Piutang</a>
<a href="{{ route('split-bills.create') }}" class="btn btn-ghost btn-block" style="margin-top: 10px"><x-icon name="utensils" size="18" /> Patungan (Bagi Rata)</a>
@endsection
