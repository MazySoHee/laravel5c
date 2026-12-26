<?php

namespace App\Http\Controllers;

use App\Models\Transaction;

/** Acara: transaksi yang dikelompokkan lewat tagar di keterangan, mis. #LiburanBali */
class EventController extends Controller
{
    public function index()
    {
        return view('events.index', ['events' => Transaction::events()]);
    }

    public function show(string $tag)
    {
        $tag = mb_strtolower($tag);
        $event = Transaction::events()->firstWhere('tag', $tag);
        abort_unless($event, 404);

        $transactions = Transaction::with(['category', 'account'])->where('description', 'like', '%#%')
            ->orderByDesc('transaction_date')->orderByDesc('id')->get()
            ->filter(fn ($t) => isset(Transaction::tagsIn($t->description)[$tag]));
        $byCategory = $transactions->where('type', 'expense')->groupBy('category_id')
            ->map(fn ($g) => ['category' => $g->first()->category, 'total' => (float) $g->sum('amount')])->sortByDesc('total')->values();

        return view('events.show', compact('event', 'transactions', 'byCategory'));
    }
}
