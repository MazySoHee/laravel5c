<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionTemplate;
use App\Models\UserTransfer;
use App\Models\WalletAddress;
use App\Models\WalletMovement;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $base = $this->filtered($request);

        $totalIncome = (clone $base)->where('type', 'income')->sum('amount');
        $totalExpense = (clone $base)->where('type', 'expense')->sum('amount');

        $transactions = $base
            ->with(['account', 'category'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('transactions.index', [
            'transactions' => $transactions,
            'accounts' => Account::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'totalIncome' => $totalIncome,
            'totalExpense' => $totalExpense,
        ]);
    }

    /** Riwayat crypto: kiriman antar pengguna + keluar/masuk wallet yang dipantau, per bulan */
    public function crypto(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $request->filled('month') ? Carbon::createFromFormat('!Y-m', $request->month) : now()->startOfMonth();
        $range = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];
        $me = $request->user()->id;

        // Ambil transaksi wallet terbaru setelah halaman terkirim; hasilnya tampil saat halaman dibuka lagi
        $wallets = WalletAddress::all();
        if ($wallets->isNotEmpty()) {
            defer(fn () => $wallets->each->syncMovements());
        }

        $transfers = UserTransfer::with(['sender', 'recipient'])
            ->whereNotNull('coin')
            ->where(fn ($q) => $q->where('sender_id', $me)->orWhere('recipient_id', $me))
            ->whereBetween('created_at', $range)
            ->get();
        $movements = WalletMovement::with('wallet')
            ->whereBetween('occurred_at', $range)
            // kiriman Sakuria dari wallet yang dipantau sudah tercatat sebagai kiriman
            ->whereNotIn('signature', UserTransfer::where('sender_id', $me)->whereNotNull('tx_signature')->pluck('tx_signature'))
            ->get();

        $entries = $transfers->map(function (UserTransfer $t) use ($me) {
            $sent = $t->sender_id === $me;
            $other = $sent ? $t->recipient : $t->sender;
            $name = match (true) {
                $sent && $t->to_address && ! $other?->solana_receive => substr($t->to_address, 0, 4).'…'.substr($t->to_address, -4),
                default => UserTransfer::maskName($other?->name),
            };

            return [
                'at' => $t->created_at,
                'coin' => $t->coin,
                'amount' => ($sent ? '-' : '').$t->amount,
                'title' => ($sent ? 'Kirim ke ' : 'Terima dari ').$name,
                'sub' => $t->tx_signature ? 'On-chain'.($t->network !== 'mainnet' ? " ({$t->network})" : '') : 'Catatan',
                'url' => $t->explorerUrl(),
                'counted' => ! $t->tx_signature || $t->network === 'mainnet', // SOL uji coba tidak bernilai
            ];
        })->concat($movements->map(fn (WalletMovement $m) => [
            'at' => $m->occurred_at,
            'coin' => $m->coin,
            'amount' => (string) $m->amount,
            'title' => ($m->amount < 0 ? 'Keluar dari ' : 'Masuk ke ').($m->wallet->label ?: 'wallet '.$m->wallet->shortAddress()),
            'sub' => $m->failed ? 'Transaksi gagal, hanya biaya' : 'Wallet',
            'url' => 'https://explorer.solana.com/tx/'.$m->signature,
            'counted' => true,
        ]))->sortByDesc('at')->values();

        $summary = [];
        foreach ($entries->where('counted', true) as $e) {
            $side = bccomp($e['amount'], '0', 10) < 0 ? 'out' : 'in';
            $summary[$e['coin']][$side] = bcadd($summary[$e['coin']][$side] ?? '0', ltrim($e['amount'], '-'), 10);
        }

        return view('transactions.crypto', compact('entries', 'summary', 'month') + ['hasWallets' => $wallets->isNotEmpty()]);
    }

    public function create()
    {
        return view('transactions.create', [
            'accounts' => Account::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        if ($request->hasFile('receipt')) {
            $data['receipt_path'] = $this->storeReceipt($request);
        }

        Transaction::record($data);

        $message = 'Transaksi berhasil ditambahkan.';
        if ($request->boolean('save_favorite')) {
            $fields = collect($data)->only(['account_id', 'category_id', 'type', 'amount', 'description'])->all();
            if (TransactionTemplate::where($fields)->exists()) {
                $message .= ' Transaksi ini sudah ada di favorit.';
            } elseif (TransactionTemplate::count() >= TransactionTemplate::MAX) {
                $message .= ' Favorit penuh (maks. '.TransactionTemplate::MAX.'), hapus salah satu di menu Favorit.';
            } else {
                TransactionTemplate::create($fields);
                $message .= ' Disimpan juga sebagai favorit di Beranda.';
            }
        }

        return redirect()->route('transactions.index')->with('success', $message);
    }

    /** Tebakan kategori & akun untuk form tambah transaksi, dari transaksi serupa milik sendiri (JSON) */
    public function guess(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['income', 'expense'])],
            'description' => ['required', 'string', 'max:500'],
        ]);
        $similar = Transaction::similarTo($data['type'], trim($data['description']));

        return response()->json($similar ? ['category_id' => $similar->category_id, 'account_id' => $similar->account_id] : (object) []);
    }

    /** Tambah kilat dari Beranda: "kopi 25rb" langsung tersimpan bila kategorinya bisa ditebak */
    public function quick(Request $request)
    {
        $request->validate(['quick' => ['required', 'string', 'max:200']], [
            'quick.required' => 'Tulis transaksinya, misalnya "kopi 25rb".',
        ]);

        $parsed = Transaction::parseQuick($request->input('quick'));
        if (! $parsed || $parsed['amount'] < 0.01 || $parsed['amount'] > 9999999999999) {
            return back()->withInput()->withErrors(['quick' => 'Jumlahnya tidak terbaca. Contoh: "kopi 25rb", "bensin 50.000", atau "+gaji 5jt".']);
        }
        if (! Account::exists()) {
            return redirect()->route('accounts.create')->with('error', 'Tambah kartu dompet dulu sebelum mencatat transaksi.');
        }

        $similar = $parsed['description'] ? Transaction::similarTo($parsed['type'], $parsed['description']) : null;
        $category = $similar ? Category::where('type', $parsed['type'])->find($similar->category_id) : null;

        if (! $category) {
            // Belum ada riwayat serupa: buka form lengkap yang sudah terisi, cukup pilih kategori
            return redirect()->route('transactions.create', ['type' => $parsed['type']])
                ->withInput(['type' => $parsed['type'], 'amount' => $parsed['amount'], 'description' => $parsed['description']])
                ->with('info', 'Pilih kategorinya sekali. Lain kali "'.($parsed['description'] ?? 'transaksi ini').'" langsung tersimpan.');
        }

        $account = Account::find($similar->account_id) ?? Account::orderBy('id')->first();
        Transaction::record($parsed + [
            'account_id' => $account->id,
            'category_id' => $category->id,
            'transaction_date' => now()->toDateString(),
        ]);

        return back()->with('success', sprintf(
            'Tercatat: %s %sRp %s · %s · %s.',
            $parsed['description'],
            $parsed['type'] === 'income' ? '+' : '-',
            number_format($parsed['amount'], 0, ',', '.'),
            $category->name,
            $account->name,
        ));
    }

    public function edit(Transaction $transaction)
    {
        return view('transactions.edit', [
            'transaction' => $transaction,
            'accounts' => Account::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Transaction $transaction)
    {
        $data = $this->validated($request);
        $oldReceipt = $transaction->receipt_path;
        if ($request->hasFile('receipt')) {
            $data['receipt_path'] = $this->storeReceipt($request);
        } elseif ($request->boolean('remove_receipt')) {
            $data['receipt_path'] = null;
        }

        DB::transaction(function () use ($transaction, $data) {
            // Ambil ulang dengan lock agar data lama untuk rollback saldo pasti terbaru
            $transaction = Transaction::lockForUpdate()->findOrFail($transaction->id);

            // Kunci akun lama & baru dengan urutan id yang sama (mencegah deadlock)
            $ids = array_unique([$transaction->account_id, (int) $data['account_id']]);
            $accounts = Account::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            // 1) Batalkan efek transaksi lama pada akun lama
            $accounts[$transaction->account_id]
                ->increment('balance', -Transaction::delta($transaction->type, $transaction->amount));

            // 2) Terapkan efek transaksi baru pada akun baru
            $accounts[(int) $data['account_id']]
                ->increment('balance', Transaction::delta($data['type'], $data['amount']));

            $transaction->update($data);
        });

        // Hapus file lama hanya setelah data tersimpan
        if ($oldReceipt && array_key_exists('receipt_path', $data) && $data['receipt_path'] !== $oldReceipt) {
            Storage::disk('local')->delete($oldReceipt);
        }

        return redirect()->route('transactions.index')
            ->with('success', 'Transaksi berhasil diperbarui.');
    }

    public function destroy(Transaction $transaction)
    {
        DB::transaction(function () use ($transaction) {
            $transaction = Transaction::lockForUpdate()->findOrFail($transaction->id);
            $account = Account::lockForUpdate()->findOrFail($transaction->account_id);

            // Batalkan efek transaksi terhadap saldo
            $account->increment('balance', -Transaction::delta($transaction->type, $transaction->amount));

            $transaction->delete(); // soft delete: foto struk tetap ada selama masih bisa diurungkan
        });

        return redirect()->route('transactions.index')
            ->with('success', 'Transaksi berhasil dihapus.')
            ->with('undo', route('transactions.restore', $transaction->id));
    }

    /** Urungkan hapus: kembalikan transaksi dan efeknya ke saldo, selama belum lewat batas waktu */
    public function restore(int $id)
    {
        $transaction = Transaction::onlyTrashed()->findOrFail($id);
        if ($transaction->deleted_at->lt(now()->subMinutes(Transaction::UNDO_MINUTES))) {
            return redirect()->route('transactions.index')->with('error', 'Waktu untuk mengurungkan sudah lewat.');
        }

        DB::transaction(function () use ($transaction) {
            $account = Account::lockForUpdate()->findOrFail($transaction->account_id);
            $account->increment('balance', Transaction::delta($transaction->type, $transaction->amount));
            $transaction->restore();
        });

        return redirect()->route('transactions.index')->with('success', 'Transaksi dikembalikan.');
    }

    /** Unduh transaksi sesuai filter aktif sebagai CSV (format Excel Indonesia: pemisah titik koma, desimal koma) */
    public function export(Request $request)
    {
        $rows = $this->filtered($request)->with(['account', 'category'])
            ->orderByDesc('transaction_date')->orderByDesc('id');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            fputcsv($out, ['Tanggal', 'Tipe', 'Akun', 'Kategori', 'Jumlah', 'Keterangan'], ';');
            foreach ($rows->lazy() as $t) {
                fputcsv($out, [
                    $t->transaction_date->format('Y-m-d'),
                    $t->type === 'income' ? 'Pemasukan' : 'Pengeluaran',
                    self::csvText($t->account?->name),
                    self::csvText($t->category?->name),
                    self::csvAmount((string) $t->amount),
                    self::csvText($t->description),
                ], ';');
            }
            fclose($out);
        }, 'sakuria-transaksi-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** "150000.00" -> "150000", "1500.50" -> "1500,5" (desimal koma ala Indonesia) */
    private static function csvAmount(string $amount): string
    {
        if (str_contains($amount, '.')) {
            $amount = rtrim(rtrim($amount, '0'), '.');
        }

        return str_replace('.', ',', $amount);
    }

    /** Cegah CSV/formula injection: teks yang diawali = + - @ dianggap rumus oleh Excel */
    private static function csvText(?string $text): string
    {
        $text = (string) $text;

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    private function filtered(Request $request)
    {
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'type' => ['nullable', Rule::in(['income', 'expense'])],
            'account_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return Transaction::query()
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('account_id'), fn ($q) => $q->where('account_id', $request->account_id))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->category_id))
            ->when($request->filled('q'), fn ($q) => $q->where('description', 'like', '%'.$request->q.'%'))
            ->when($request->filled('month'), function ($q) use ($request) {
                $date = Carbon::createFromFormat('!Y-m', $request->month);
                $q->whereBetween('transaction_date', [
                    $date->copy()->startOfMonth()->toDateString(),
                    $date->copy()->endOfMonth()->toDateString(),
                ]);
            });
    }

    /** Foto struk hanya bisa dibuka pemiliknya (route binding memakai scope user) */
    public function receipt(Transaction $transaction)
    {
        abort_unless($transaction->receipt_path && Storage::disk('local')->exists($transaction->receipt_path), 404);

        return Storage::disk('local')->response($transaction->receipt_path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function storeReceipt(Request $request): string
    {
        return $request->file('receipt')->store('receipts/'.$request->user()->id, 'local');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate(self::rules($request) + [
            'transaction_date' => ['required', 'date'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'receipt.mimes' => 'Foto struk harus berupa JPG, PNG, atau WEBP.',
            'receipt.max' => 'Ukuran foto struk maksimal 5 MB.',
            // Server menolak file di atas upload_max_filesize sebelum sampai ke aturan 'max'
            'receipt.uploaded' => 'Foto struk gagal diunggah, kemungkinan ukurannya terlalu besar. Coba foto dengan resolusi lebih kecil.',
        ]);
        unset($data['receipt']);

        return $data;
    }

    /** Aturan bersama transaksi & transaksi berulang: akun dan kategori harus milik user, tipe kategori harus cocok */
    public static function rules(Request $request): array
    {
        return [
            'account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where('user_id', $request->user()->id),
            ],
            'type' => ['required', Rule::in(['income', 'expense'])],
            // Kategori harus ada DAN tipenya cocok dengan tipe transaksi
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $request->user()->id)
                    ->where('type', $request->input('type')),
            ],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999'],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }
}
