<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Transaction;

class BudgetController extends Controller
{
    public function index()
    {
        $spent = Transaction::expenseByCategory(
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        );

        [$budgeted, $unbudgeted] = Category::where('type', 'expense')->orderBy('name')->get()
            ->partition(fn ($c) => $c->monthly_budget > 0);

        // Yang paling kritis tampil paling atas
        $budgets = $budgeted
            ->map(fn ($c) => ['category' => $c] + $c->budgetStatus($spent[$c->id] ?? 0))
            ->sortByDesc('pct')
            ->values();

        return view('budgets.index', [
            'budgets' => $budgets,
            'unbudgeted' => $unbudgeted,
            'spent' => $spent,
            'totalLimit' => $budgets->sum('limit'),
            'totalSpent' => $budgets->sum('spent'),
            'plan' => Category::plan503020(),
        ]);
    }

    /** Terapkan saran 50/30/20 sebagai anggaran bulanan kategori */
    public function apply()
    {
        $plan = Category::plan503020();
        if (! $plan) {
            return back()->with('error', 'Belum ada pemasukan 3 bulan terakhir untuk dihitung.');
        }
        $count = 0;
        foreach (['needs', 'wants'] as $group) {
            foreach ($plan[$group]['categories'] as $row) {
                $row['category']->update(['monthly_budget' => max($row['budget'], 1000)]);
                $count++;
            }
        }

        return redirect()->route('budgets.index')->with('success', "Anggaran 50/30/20 diterapkan ke {$count} kategori.");
    }
}
