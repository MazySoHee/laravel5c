<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::withCount('transactions')->orderBy('name')->get()->groupBy('type');

        return view('categories.index', compact('categories'));
    }

    public function create()
    {
        return view('categories.create', ['category' => null]);
    }

    public function store(Request $request)
    {
        Category::create($this->validated($request));

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function edit(Category $category)
    {
        return view('categories.edit', compact('category'));
    }

    public function update(Request $request, Category $category)
    {
        $data = $this->validated($request, $category);

        // Transaksi lama harus tetap cocok dengan tipe kategorinya
        if ($data['type'] !== $category->type && $category->transactions()->exists()) {
            return back()->withInput()->withErrors([
                'type' => 'Tipe tidak bisa diubah karena kategori ini sudah dipakai transaksi.',
            ]);
        }

        $category->update($data);

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil diperbarui.');
    }

    public function destroy(Category $category)
    {
        $used = $category->transactions()->count();
        if (RecurringTransaction::where('category_id', $category->id)->exists()) {
            return back()->with('error', "Kategori \"{$category->name}\" masih dipakai transaksi berulang. Hentikan jadwalnya dulu.");
        }
        if (Subscription::where('category_id', $category->id)->exists()) {
            return back()->with('error', "Kategori \"{$category->name}\" masih dipakai langganan. Ganti kategori langganannya dulu.");
        }
        if ($used > 0) {
            return back()->with('error', "Kategori \"{$category->name}\" masih dipakai {$used} transaksi, jadi tidak bisa dihapus.");
        }
        // Transaksi yang baru dihapus (masih bisa diurungkan) ikut dihapus permanen agar kategori bisa dihapus
        $category->transactions()->onlyTrashed()->get()->each->forceDelete();

        $category->delete();

        return redirect()->route('categories.index')->with('success', 'Kategori berhasil dihapus.');
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['income', 'expense'])],
            'name' => [
                'required', 'string', 'max:50',
                // Nama unik per user & tipe
                Rule::unique('categories')
                    ->where('user_id', $request->user()->id)
                    ->where('type', $request->input('type'))
                    ->ignore($category),
            ],
            'icon' => ['nullable', Rule::in(array_keys(Category::ICONS))],
            'monthly_budget' => ['nullable', 'numeric', 'min:1', 'max:9999999999999'],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Kategori dengan nama ini sudah ada.',
            'type.required' => 'Pilih tipe kategori.',
            'monthly_budget.min' => 'Anggaran minimal Rp 1, atau kosongkan jika tanpa batas.',
        ]);

        // Anggaran hanya berlaku untuk kategori pengeluaran
        if ($data['type'] !== 'expense') {
            $data['monthly_budget'] = null;
        }

        return $data;
    }
}
