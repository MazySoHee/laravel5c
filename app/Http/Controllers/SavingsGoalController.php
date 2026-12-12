<?php

namespace App\Http\Controllers;

use App\Models\SavingsGoal;
use Illuminate\Http\Request;

class SavingsGoalController extends Controller
{
    public function index()
    {
        return view('goals.index', ['goals' => SavingsGoal::orderBy('target_date')->orderBy('id')->get()]);
    }

    public function create()
    {
        return view('goals.create');
    }

    public function store(Request $request)
    {
        SavingsGoal::create($this->validated($request));

        return redirect()->route('goals.index')->with('success', 'Target tabungan dibuat.');
    }

    public function edit(SavingsGoal $goal)
    {
        return view('goals.edit', compact('goal'));
    }

    public function update(Request $request, SavingsGoal $goal)
    {
        $goal->update($this->validated($request));

        return redirect()->route('goals.index')->with('success', 'Target tabungan diperbarui.');
    }

    public function deposit(Request $request, SavingsGoal $goal)
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:9999999999999']], [
            'amount.required' => 'Isi jumlah setoran.',
            'amount.min'      => 'Setoran minimal Rp 1.',
        ]);
        $goal->increment('saved_amount', $data['amount']);

        $message = $goal->fresh()->remaining() <= 0 ? 'Selamat, target "' . $goal->name . '" tercapai!' : 'Setoran dicatat.';

        return redirect()->route('goals.index')->with('success', $message);
    }

    public function destroy(SavingsGoal $goal)
    {
        $goal->delete();

        return redirect()->route('goals.index')->with('success', 'Target tabungan dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'          => ['required', 'string', 'max:100'],
            'target_amount' => ['required', 'numeric', 'min:1', 'max:9999999999999'],
            'saved_amount'  => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'target_date'   => ['nullable', 'date'],
        ], [
            'name.required'          => 'Nama target wajib diisi.',
            'target_amount.required' => 'Jumlah target wajib diisi.',
            'target_amount.min'      => 'Jumlah target minimal Rp 1.',
            'saved_amount.min'       => 'Jumlah terkumpul tidak boleh negatif.',
        ]);
        $data['saved_amount'] ??= 0; // kolom kosong dikirim sebagai null

        return $data;
    }
}
