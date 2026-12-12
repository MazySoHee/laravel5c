@extends('layouts.app')

@section('title', 'Target Tabungan')
@section('back', route('profile'))

@section('content')
@php $rp = fn ($n) => 'Rp ' . number_format($n, 0, ',', '.'); @endphp
<p class="page-sub" style="margin-bottom: 12px">Pantau tabungan untuk mudik, dana darurat, atau barang impian.</p>

@if ($goals->isEmpty())
    <section class="panel">
        <div class="empty">
            <span class="empty-icon"><x-icon name="target" size="26" /></span>
            <strong>Belum ada target</strong>
            <span>Buat target pertamamu, misalnya "Dana darurat Rp 5 juta".</span>
        </div>
    </section>
@else
    <ul class="panel list" aria-label="Daftar target tabungan">
        @foreach ($goals as $goal)
            @php $pct = $goal->pct(); $done = $goal->remaining() <= 0; @endphp
            <li>
                <a href="{{ route('goals.edit', $goal) }}" class="list-item meter-row">
                    <span class="meter-head">
                        <span class="cat-icon {{ $done ? 'income' : '' }}" aria-hidden="true"><x-icon :name="$done ? 'check' : 'target'" /></span>
                        <span class="list-body">
                            <span class="list-title">{{ $goal->name }}</span>
                            <span class="list-sub">{{ $rp($goal->saved_amount) }} dari {{ $rp($goal->target_amount) }}</span>
                        </span>
                        @if ($done)
                            <span class="meter-state is-ok"><x-icon name="check-circle" size="16" /> Tercapai</span>
                        @endif
                    </span>
                    <span class="meter" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}"
                          aria-label="{{ $goal->name }} terkumpul {{ $pct }} persen">
                        <span class="meter-fill is-ok" style="width: {{ $pct }}%"></span>
                    </span>
                    <span class="meter-foot">
                        <span>{{ $pct }}% terkumpul</span>
                        <span>
                            @if ($need = $goal->monthlyNeeded())
                                {{ $rp($need) }}/bulan sampai {{ $goal->target_date->translatedFormat('M Y') }}
                            @elseif (! $done)
                                Kurang {{ $rp($goal->remaining()) }}
                            @endif
                        </span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
@endif

<a href="{{ route('goals.create') }}" class="btn btn-block" style="margin-top: 16px"><x-icon name="plus" size="18" /> Buat Target</a>
@endsection
