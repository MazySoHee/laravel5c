<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Illuminate\Http\Request;

/** Rekap tahunan: ringkasan satu tahun keuangan */
class YearRecapController extends Controller
{
    public function show(Request $request, ?int $year = null)
    {
        $year ??= now()->year;
        abort_unless($year >= 2000 && $year <= now()->year, 404);

        return view('recap.show', ['year' => $year, 'recap' => Transaction::yearRecap($year)]);
    }
}
