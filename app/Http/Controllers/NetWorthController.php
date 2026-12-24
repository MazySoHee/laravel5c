<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\CryptoHolding;
use App\Models\Debt;
use App\Models\Transaction;

/** Kekayaan bersih: saldo akun + crypto + piutang − utang, beserta tren 6 bulan */
class NetWorthController extends Controller
{
    public function index()
    {
        $crypto = CryptoHolding::portfolio();
        $debts = Debt::openAt(now());
        $cash = (float) Account::sum('balance');

        // Tren akhir bulan; crypto memakai nilai sekarang karena harga lampau tidak disimpan
        $history = collect(range(5, 0))->map(function ($ago) use ($crypto) {
            $at = $ago === 0 ? today() : today()->subMonthsNoOverflow($ago)->endOfMonth();
            $d = Debt::openAt($at);

            return ['at' => $at, 'total' => Account::totalAt($at) + $crypto['value'] + $d['receivable'] - $d['payable']];
        });

        return view('networth.index', [
            'cash' => $cash,
            'crypto' => $crypto,
            'receivable' => $debts['receivable'],
            'payable' => $debts['payable'],
            'total' => $cash + $crypto['value'] + $debts['receivable'] - $debts['payable'],
            'history' => $history,
            'emergency' => Transaction::emergencyFund(),
        ]);
    }
}
