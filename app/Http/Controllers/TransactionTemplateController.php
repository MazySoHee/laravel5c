<?php

namespace App\Http\Controllers;

use App\Models\TransactionTemplate;

class TransactionTemplateController extends Controller
{
    public function index()
    {
        return view('favorites.index', [
            'favorites' => TransactionTemplate::with(['account', 'category'])->orderBy('id')->get(),
        ]);
    }

    /** Sekali ketuk: catat transaksi favorit dengan tanggal hari ini */
    public function use(TransactionTemplate $favorite)
    {
        $favorite->record();

        return back()->with('success', sprintf(
            'Tercatat: %s %sRp %s · %s.',
            $favorite->label(),
            $favorite->type === 'income' ? '+' : '-',
            number_format($favorite->amount, 0, ',', '.'),
            $favorite->account->name,
        ));
    }

    public function destroy(TransactionTemplate $favorite)
    {
        $favorite->delete();

        return redirect()->route('favorites.index')->with('success', 'Favorit dihapus.');
    }
}
