<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Debt;
use App\Models\SavingsGoal;
use App\Models\Subscription;
use App\Models\Transaction;
use Illuminate\Http\Request;

/** Satu kotak cari untuk transaksi, akun, utang-piutang, langganan, dan target tabungan */
class SearchController extends Controller
{
    public const LIMIT = 30;

    public function index(Request $request)
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']], ['q.max' => 'Kata kunci maksimal 100 karakter.']);
        $q = trim((string) $request->q);
        if (mb_strlen($q) < 2) {
            return view('search.index', ['q' => $q, 'results' => null]);
        }

        // % dan _ diketik pengguna dicari apa adanya, bukan sebagai wildcard
        $like = '%'.addcslashes($q, '%_\\').'%';

        $transactions = Transaction::with(['category', 'account'])
            ->where(fn ($w) => $w->where('description', 'like', $like)
                ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $like)))
            ->orderByDesc('transaction_date')->orderByDesc('id')
            ->limit(self::LIMIT + 1)->get();

        return view('search.index', [
            'q' => $q,
            'results' => [
                'transactions' => $transactions->take(self::LIMIT),
                'moreTransactions' => $transactions->count() > self::LIMIT,
                'accounts' => Account::where('name', 'like', $like)->orderBy('name')->get(),
                'debts' => Debt::where(fn ($w) => $w->where('person', 'like', $like)->orWhere('note', 'like', $like))->orderByDesc('id')->get(),
                'subscriptions' => Subscription::where('name', 'like', $like)->orderBy('name')->get(),
                'goals' => SavingsGoal::where('name', 'like', $like)->orderBy('name')->get(),
            ],
        ]);
    }
}
