@extends('layouts.app')

@section('title', 'Cari')
@section('back', route('dashboard'))

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.'); @endphp

<form action="{{ route('search') }}" method="GET" class="panel quick-add" role="search">
    <label class="label" for="q">Cari transaksi, akun, utang, langganan, atau target</label>
    <div class="quick-row">
        <input class="input" type="search" id="q" name="q" value="{{ $q }}" maxlength="100" placeholder="mis. kopi, Andi, Netflix"
               autocomplete="off" enterkeyhint="search" @if ($results === null) autofocus @endif>
        <button type="submit" class="btn" aria-label="Cari"><x-icon name="search" size="20" /></button>
    </div>
    @error('q') <div class="error-text">{{ $message }}</div> @enderror
</form>

@if ($results === null)
    @if ($q !== '') <p class="hint">Ketik minimal 2 huruf.</p> @endif
@elseif (collect($results)->except('moreTransactions')->every(fn ($r) => $r->isEmpty()))
    <section class="panel"><div class="empty"><span class="empty-icon"><x-icon name="search" size="26" /></span><span>Tidak ada yang cocok dengan “{{ $q }}”.</span></div></section>
@else
    @if ($results['transactions']->isNotEmpty())
        <div class="section-head">
            <h2 class="section-title">Transaksi</h2>
            @if ($results['moreTransactions'])
                <a href="{{ route('transactions.index', ['q' => $q]) }}" class="link">Lihat semua</a>
            @endif
        </div>
        <ul class="panel list" aria-label="Transaksi yang cocok">
            @foreach ($results['transactions'] as $t)
                <li>
                    <a href="{{ route('transactions.edit', $t) }}" class="list-item">
                        <span class="cat-icon {{ $t->type === 'income' ? 'income' : '' }}" aria-hidden="true"><x-cat-icon :icon="$t->category?->icon" :label="$t->category?->name" /></span>
                        <span class="list-body"><span class="list-title">{{ $t->description ?: $t->category?->name }}</span>
                            <span class="list-sub">{{ $t->category?->name }} · {{ $t->transaction_date->translatedFormat('j M Y') }}</span></span>
                        <span class="amount money {{ $t->type === 'income' ? 'is-income' : 'is-expense' }}">{{ $t->type === 'income' ? '+' : '-' }}{{ $rp($t->amount) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    @php
        $others = collect()
            ->concat($results['accounts']->map(fn ($a) => [route('accounts.show', $a), 'wallet', $a->name, 'Akun', $rp($a->balance)]))
            ->concat($results['debts']->map(fn ($d) => [route('debts.edit', $d), 'landmark', $d->person, ($d->type === 'payable' ? 'Utang' : 'Piutang') . ($d->paid_at ? ' · lunas' : ''), $rp($d->amount)]))
            ->concat($results['subscriptions']->map(fn ($s) => [route('subscriptions.edit', $s), 'repeat', $s->name, 'Langganan', $rp($s->amount)]))
            ->concat($results['goals']->map(fn ($g) => [route('goals.edit', $g), 'target', $g->name, 'Target tabungan', $rp($g->saved_amount) . ' / ' . $rp($g->target_amount)]));
    @endphp
    @if ($others->isNotEmpty())
        <div class="section-head"><h2 class="section-title">Lainnya</h2></div>
        <ul class="panel list" aria-label="Akun, utang, langganan, dan target yang cocok">
            @foreach ($others as [$url, $icon, $title, $sub, $value])
                <li>
                    <a href="{{ $url }}" class="list-item">
                        <span class="cat-icon" aria-hidden="true"><x-icon :name="$icon" /></span>
                        <span class="list-body"><span class="list-title">{{ $title }}</span><span class="list-sub">{{ $sub }}</span></span>
                        <span class="amount money">{{ $value }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
@endif
@endsection
