<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;

class DashboardController extends Controller
{
    public function index()
    {
        // Total saldo dari seluruh akun
        $totalBalance = Account::sum('balance');

        // Jumlah akun yang terdaftar
        $totalAccounts = Account::count();

        // Total seluruh transaksi
        $totalTransactions = Transaction::count();

        // Pemasukan & pengeluaran bulan ini
        $monthly = Transaction::whereBetween('transaction_date', [
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        ]);

        $monthlyIncome  = (clone $monthly)->where('type', 'income')->sum('amount');
        $monthlyExpense = (clone $monthly)->where('type', 'expense')->sum('amount');

        // 5 transaksi terbaru
        $recentTransactions = Transaction::with(['account', 'category'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        // Status anggaran bulan ini (untuk peringatan di Beranda)
        $spent = Transaction::expenseByCategory(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());
        $budgetStates = Category::where('type', 'expense')->whereNotNull('monthly_budget')->get()
            ->map(fn ($c) => $c->budgetStatus($spent[$c->id] ?? 0)['state'] ?? null)
            ->filter()
            ->countBy();

        // Nilai crypto: harga hanya diambil bila pengguna punya aset crypto
        $holdings = \App\Models\CryptoHolding::all();
        $prices = $holdings->isEmpty() ? [] : \App\Models\CryptoHolding::prices();
        $cryptoValue = $holdings->isEmpty() ? null : $holdings->sum(fn ($h) => $h->value($prices) ?? 0);

        // Langganan yang ditagih dalam 7 hari ke depan
        $upcomingSubs = \App\Models\Subscription::where('next_billing_on', '<=', today()->addDays(7))->orderBy('next_billing_on')->get();

        // Kirim semua data ke tampilan dashboard
        // Kartu yang tampil bertumpuk di Beranda
        $accounts = Account::orderBy('id')->limit(4)->get();

        return view('dashboard', compact(
            'accounts',
            'budgetStates',
            'cryptoValue',
            'upcomingSubs',
            'totalBalance',
            'totalAccounts',
            'totalTransactions',
            'monthlyIncome',
            'monthlyExpense',
            'recentTransactions'
        ));
    }
}
