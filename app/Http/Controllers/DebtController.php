<?php

namespace App\Http\Controllers;

use App\Models\Debt;
use Illuminate\Http\Request;

class DebtController extends Controller
{
    public function index()
    {
        // Belum lunas di atas, yang jatuh temponya paling dekat dulu; tanpa tenggat di akhir
        $debts = Debt::orderByRaw('paid_at IS NOT NULL')->orderByRaw('due_date IS NULL')->orderBy('due_date')->latest('id')->get();
        $open = $debts->whereNull('paid_at');

        return view('debts.index', [
            'debts' => $debts,
            'payable' => $open->where('type', 'payable')->sum('amount'),
            'receivable' => $open->where('type', 'receivable')->sum('amount'),
        ]);
    }

    public function create(Request $request)
    {
        return view('debts.create', ['type' => $request->query('type') === 'receivable' ? 'receivable' : 'payable']);
    }

    public function store(Request $request)
    {
        Debt::create($this->validated($request));

        return redirect()->route('debts.index')->with('success', 'Catatan utang/piutang disimpan.');
    }

    public function edit(Debt $debt)
    {
        return view('debts.edit', compact('debt'));
    }

    public function update(Request $request, Debt $debt)
    {
        $debt->update($this->validated($request));

        return redirect()->route('debts.index')->with('success', 'Catatan diperbarui.');
    }

    public function togglePaid(Debt $debt)
    {
        $debt->update(['paid_at' => $debt->paid_at ? null : now()]);

        return redirect()->route('debts.index')->with('success', $debt->paid_at ? 'Ditandai lunas.' : 'Ditandai belum lunas.');
    }

    public function destroy(Debt $debt)
    {
        $debt->delete();

        return redirect()->route('debts.index')->with('success', 'Catatan dihapus.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => ['required', 'in:payable,receivable'],
            'person' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:1', 'max:9999999999999'],
            'due_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'type.required' => 'Pilih utang atau piutang.',
            'type.in' => 'Tipe tidak valid.',
            'person.required' => 'Nama orang wajib diisi.',
            'amount.required' => 'Jumlah wajib diisi.',
            'amount.min' => 'Jumlah minimal Rp 1.',
            'due_date.date' => 'Tanggal jatuh tempo tidak valid.',
        ]);
    }
}
