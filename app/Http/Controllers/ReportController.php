<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        $month = $request->filled('month')
            ? Carbon::createFromFormat('!Y-m', $request->month)
            : now()->startOfMonth();
        $start = $month->copy()->startOfMonth()->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();

        // Pengeluaran per kategori bulan ini, terbesar dulu
        $totals = Transaction::expenseByCategory($start, $end);
        $prevMonth = $month->copy()->subMonth();
        $prevTotals = Transaction::expenseByCategory($prevMonth->copy()->startOfMonth()->toDateString(), $prevMonth->copy()->endOfMonth()->toDateString());
        $categories = Category::whereIn('id', $totals->keys())->get()->keyBy('id');
        $byCategory = $totals->sortDesc()->map(fn ($total, $id) => [
            'name' => $categories[$id]->name,
            'icon' => $categories[$id]->icon,
            'total' => $total,
            'prev' => $prevTotals[$id] ?? 0.0,
        ])->values();
        // Kategori dengan kenaikan rupiah terbesar dibanding bulan lalu (hanya yang pernah ada bulan lalu)
        $biggestRise = $byCategory->filter(fn ($c) => $c['prev'] > 0 && $c['total'] > $c['prev'])
            ->sortByDesc(fn ($c) => $c['total'] - $c['prev'])->first();

        $monthIncome = (float) Transaction::where('type', 'income')->whereBetween('transaction_date', [$start, $end])->sum('amount');

        // Tren 6 bulan sampai bulan terpilih.
        // shortcut: dijumlah di PHP agar sama di MySQL & SQLite (tes); pindah ke GROUP BY SQL jika data sudah ratusan ribu baris
        $from = $month->copy()->subMonths(5)->startOfMonth();
        $rows = Transaction::whereBetween('transaction_date', [$from->toDateString(), $end])
            ->get(['type', 'amount', 'transaction_date']);
        $trend = collect(range(0, 5))->map(function ($i) use ($from, $rows) {
            $m = $from->copy()->addMonths($i);
            $inMonth = $rows->filter(fn ($r) => $r->transaction_date->isSameMonth($m));

            return [
                'label' => $m->translatedFormat('M Y'),
                'income' => (float) $inMonth->where('type', 'income')->sum('amount'),
                'expense' => (float) $inMonth->where('type', 'expense')->sum('amount'),
            ];
        });

        return view('reports.index', [
            'month' => $month,
            'byCategory' => $byCategory,
            'monthIncome' => $monthIncome,
            'monthExpense' => $totals->sum(),
            'trend' => $trend,
            'prevMonth' => $prevMonth,
            'prevIncome' => $trend[4]['income'],
            'prevExpense' => $trend[4]['expense'],
            'biggestRise' => $biggestRise,
        ]);
    }
}
