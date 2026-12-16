<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    public function index()
    {
        $items = Subscription::with(['account', 'category'])->orderBy('next_billing_on')->get();

        return view('subscriptions.index', [
            'items'        => $items,
            'monthlyTotal' => $items->sum(fn ($s) => $s->monthlyCost()),
        ]);
    }

    public function create()
    {
        return view('subscriptions.create', $this->formData());
    }

    public function store(Request $request)
    {
        $item = Subscription::create($this->validated($request));
        // Jika tagihannya hari ini, langsung dicatat tanpa menunggu jadwal harian
        $item->runDue();

        return redirect()->route('subscriptions.index')->with('success', 'Langganan disimpan.');
    }

    public function edit(Subscription $subscription)
    {
        return view('subscriptions.edit', $this->formData() + ['item' => $subscription]);
    }

    public function update(Request $request, Subscription $subscription)
    {
        $subscription->update($this->validated($request));
        $subscription->runDue();

        return redirect()->route('subscriptions.index')->with('success', 'Langganan diperbarui.');
    }

    public function destroy(Subscription $subscription)
    {
        $subscription->delete();

        return redirect()->route('subscriptions.index')->with('success', 'Langganan dihentikan. Pengeluaran yang sudah tercatat tidak dihapus.');
    }

    private function formData(): array
    {
        return [
            'accounts'   => Account::orderBy('name')->get(),
            'categories' => Category::where('type', 'expense')->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request): array
    {
        $userId = $request->user()->id;
        $data = $request->validate([
            'name'            => ['required', 'string', 'max:100'],
            'amount'          => ['required', 'numeric', 'min:0.01', 'max:9999999999999'],
            'cycle'           => ['required', Rule::in(array_keys(Subscription::CYCLES))],
            // Tidak boleh tanggal lampau: tagihan lama akan ikut tercatat semuanya
            'next_billing_on' => ['required', 'date', 'after_or_equal:today'],
            'account_id'      => ['required', 'integer', Rule::exists('accounts', 'id')->where('user_id', $userId)],
            'category_id'     => ['required', 'integer', Rule::exists('categories', 'id')->where('user_id', $userId)->where('type', 'expense')],
        ], [
            'name.required'                  => 'Nama langganan wajib diisi.',
            'amount.required'                => 'Harga wajib diisi.',
            'amount.min'                     => 'Harga minimal Rp 0,01.',
            'next_billing_on.required'       => 'Tanggal tagihan berikutnya wajib diisi.',
            'next_billing_on.after_or_equal' => 'Tanggal tagihan berikutnya tidak boleh sebelum hari ini.',
            'account_id.required'            => 'Pilih akun pembayaran.',
            'category_id.required'           => 'Pilih kategori pengeluaran.',
        ]);
        $data['billing_day'] = Carbon::parse($data['next_billing_on'])->day;

        return $data;
    }
}
