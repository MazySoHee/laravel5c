<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Transaction extends Model
{
    use BelongsToUser, Prunable, SoftDeletes;

    /** Lama transaksi terhapus bisa diurungkan; sesudahnya dihapus permanen oleh `model:prune` */
    public const UNDO_MINUTES = 10;

    /** Patokan umum dana darurat: minimal 3 bulan, ideal 6 bulan pengeluaran */
    public const EMERGENCY_MIN = 3;

    public const EMERGENCY_TARGET = 6;

    protected $fillable = [
        'user_id',
        'account_id',
        'category_id',
        'amount',
        'transaction_date',
        'type',
        'description',
        'receipt_path',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transaction_date' => 'date',
    ];

    protected static function booted(): void
    {
        // Foto struk ikut dihapus saat transaksi dihapus permanen
        static::forceDeleted(function (self $transaction) {
            if ($transaction->receipt_path) {
                Storage::disk('local')->delete($transaction->receipt_path);
            }
        });
    }

    public function prunable()
    {
        return static::onlyTrashed()->where('deleted_at', '<=', now()->subMinutes(self::UNDO_MINUTES));
    }

    /** Simpan transaksi baru dan perbarui saldo akunnya dalam satu transaksi database */
    public static function record(array $data): self
    {
        return DB::transaction(function () use ($data) {
            $account = Account::lockForUpdate()->findOrFail($data['account_id']);
            $transaction = static::create($data);
            $account->increment('balance', static::delta($data['type'], $data['amount']));

            return $transaction;
        });
    }

    /**
     * Baca catatan singkat seperti "kopi 25rb", "bensin 1,5jt", atau "+gaji 5.000.000".
     * Awalan "+" berarti pemasukan. Angka terakhir di teks dianggap jumlahnya.
     *
     * @return array{type: string, amount: float, description: ?string}|null
     */
    public static function parseQuick(string $text): ?array
    {
        $text = trim($text);
        $type = str_starts_with($text, '+') ? 'income' : 'expense';
        $text = ltrim($text, '+- ');

        $pattern = '/(?<![\pL\d])(?:rp\.?\s*)?(\d+(?:[.,]\d+)*)\s*(rb|ribu|k|jt|juta)?(?![\pL\d])/iu';
        if (! preg_match_all($pattern, $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $hit = end($found);
        [$number, $unit] = [$hit[1][0], strtolower($hit[2][0] ?? '')];

        // "25.000" / "1,250,000" = pemisah ribuan; "1,5" / "2.5" = desimal (dipakai bersama rb/jt)
        $amount = preg_match('/^\d{1,3}([.,]\d{3})+$/', $number)
            ? (float) preg_replace('/[.,]/', '', $number)
            : (float) str_replace(',', '.', $number);
        $amount *= match ($unit) {
            'rb', 'ribu', 'k' => 1_000,
            'jt', 'juta' => 1_000_000,
            default => 1,
        };

        $description = trim(preg_replace('/\s+/u', ' ', substr_replace($text, ' ', $hit[0][1], strlen($hit[0][0]))));

        return [
            'type' => $type,
            'amount' => round($amount, 2),
            'description' => $description === '' ? null : mb_strtoupper(mb_substr($description, 0, 1)).mb_substr($description, 1),
        ];
    }

    /**
     * Cari transaksi lama dengan keterangan serupa untuk menebak kategori dan akun.
     * Dicocokkan di PHP, bukan SQL, karena collation MySQL lokal menganggap semua emoji sama.
     */
    public static function similarTo(string $type, string $description): ?self
    {
        $key = mb_strtolower($description);
        $firstWord = strtok($key, ' ');
        $recent = static::where('type', $type)->whereNotNull('description')
            ->latest('id')->limit(300)->get(['id', 'account_id', 'category_id', 'description']);

        return $recent->first(fn ($t) => mb_strtolower($t->description) === $key)
            ?? $recent->first(fn ($t) => strtok(mb_strtolower($t->description), ' ') === $firstWord);
    }

    /**
     * Wawasan pengeluaran bulan berjalan untuk Beranda. Pembandingnya periode yang sama
     * bulan lalu (tanggal 1 s.d. hari ini) supaya awal bulan tidak terlihat "hemat" palsu.
     *
     * @return list<array{icon: string, tone: string, title: string, sub: string, amount: float}>
     */
    public static function insights(?Carbon $today = null): array
    {
        $today ??= now();
        $start = $today->copy()->startOfMonth();
        $prevStart = $start->copy()->subMonth();
        $prevEnd = $prevStart->copy()->addDays(min($today->day, $prevStart->daysInMonth) - 1);

        // Akhir rentang pakai 23:59:59: SQLite (tes) menyimpan tanggal sebagai '2027-02-28 00:00:00'
        $now = static::expenseByCategory($start->toDateString(), $today->toDateString().' 23:59:59');
        $total = $now->sum();
        if ($total <= 0) {
            return [];
        }
        $prev = static::expenseByCategory($prevStart->toDateString(), $prevEnd->toDateString().' 23:59:59');
        $prevTotal = $prev->sum();
        $names = Category::whereIn('id', $now->keys())->pluck('name', 'id');
        $pct = fn ($a, $b) => (int) round(abs($a - $b) / $b * 100);
        $range = '1–'.$prevEnd->day.' '.$prevStart->translatedFormat('F');
        $out = [];

        if ($prevTotal > 0 && $pct($total, $prevTotal) >= 5) {
            $up = $total > $prevTotal;
            $out[] = [
                'icon' => $up ? 'arrow-up-circle' : 'arrow-down-circle', 'tone' => $up ? 'expense' : 'income',
                'title' => 'Pengeluaran '.($up ? 'naik ' : 'turun ').$pct($total, $prevTotal).'%',
                'sub' => "Dibanding tanggal {$range}", 'amount' => $total,
            ];
        }

        $rise = $now->filter(fn ($v, $id) => ($prev[$id] ?? 0) > 0 && $v > $prev[$id] && $pct($v, $prev[$id]) >= 10)
            ->sortByDesc(fn ($v, $id) => $v - $prev[$id]);
        if ($id = $rise->keys()->first()) {
            $out[] = [
                'icon' => 'trending-up', 'tone' => 'expense',
                'title' => $names[$id].' naik '.$pct($now[$id], $prev[$id]).'%',
                'sub' => 'Kategori yang paling naik dari bulan lalu', 'amount' => $now[$id],
            ];
        }

        $topId = $now->sortDesc()->keys()->first();
        $out[] = [
            'icon' => 'bar-chart', 'tone' => '',
            'title' => 'Terbesar: '.$names[$topId].' ('.(int) round($now[$topId] / $total * 100).'%)',
            'sub' => 'Dari seluruh pengeluaran bulan ini', 'amount' => $now[$topId],
        ];
        $out[] = [
            'icon' => 'equal', 'tone' => '',
            'title' => 'Rata-rata per hari',
            'sub' => 'Tanggal 1 sampai hari ini ('.$today->day.' hari)', 'amount' => round($total / $today->day),
        ];

        return array_slice($out, 0, 3);
    }

    /**
     * Perkiraan total saldo di akhir bulan: saldo sekarang + pemasukan terjadwal
     * - tagihan terjadwal (transaksi berulang & langganan) - belanja harian x sisa hari.
     * Belanja harian = rata-rata pengeluaran bulan ini di luar tagihan terjadwal.
     *
     * @return array{balance: float, income: float, bills: float, perDay: float, days: int, daily: float, end: float}
     */
    public static function projection(?Carbon $today = null): array
    {
        $today ??= now();
        $endOfMonth = $today->copy()->endOfMonth();
        $period = [$today->toDateString(), $endOfMonth->toDateString()];

        // Jadwal yang belum dicatat bulan ini (penjadwal memajukan tanggalnya setelah mencatat)
        $recurring = RecurringTransaction::whereBetween('next_run_on', $period)->get();
        $subs = Subscription::whereBetween('next_billing_on', $period)->get();
        $income = (float) $recurring->where('type', 'income')->sum('amount');
        $bills = (float) $recurring->where('type', 'expense')->sum('amount') + (float) $subs->sum('amount');

        // shortcut: tagihan dikenali dari keterangan + jumlah yang sama; tagihan yang keterangannya diubah tetap terhitung belanja harian
        $scheduled = RecurringTransaction::where('type', 'expense')->get()->toBase()->map(fn ($r) => $r->description.'|'.(float) $r->amount)
            ->merge(Subscription::all()->map(fn ($s) => 'Langganan '.$s->name.'|'.(float) $s->amount))
            ->flip();
        $spent = static::where('type', 'expense')
            ->whereBetween('transaction_date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString().' 23:59:59'])
            ->get(['description', 'amount'])
            ->reject(fn ($t) => $scheduled->has($t->description.'|'.(float) $t->amount))
            ->sum('amount');

        $perDay = round($spent / $today->day);
        $days = (int) $today->copy()->startOfDay()->diffInDays($endOfMonth->copy()->startOfDay());
        $balance = (float) Account::sum('balance');

        return [
            'balance' => $balance, 'income' => $income, 'bills' => $bills,
            'perDay' => $perDay, 'days' => $days, 'daily' => $perDay * $days,
            'end' => $balance + $income - $bills - $perDay * $days,
        ];
    }

    /** Pengaruh transaksi ke saldo: income = +amount, expense = -amount */
    public static function delta(string $type, $amount): float
    {
        return $type === 'income' ? (float) $amount : -(float) $amount;
    }

    /**
     * Total pengeluaran per kategori dalam rentang tanggal: [category_id => total].
     */
    /**
     * Dana darurat: berapa bulan saldo semua akun bisa menutup pengeluaran rata-rata
     * 3 bulan penuh terakhir (bulan tanpa pengeluaran tidak dihitung). Null bila belum ada data.
     *
     * @return array{balance: float, monthly: float, months: float, basis: int, state: string}|null
     */
    public static function emergencyFund(?Carbon $today = null): ?array
    {
        $today ??= now();
        $start = $today->copy()->startOfMonth()->subMonths(3);
        $end = $today->copy()->startOfMonth()->subDay();
        $adjustment = Category::where('name', 'Penyesuaian Saldo')->pluck('id');

        $perMonth = static::where('type', 'expense')->whereNotIn('category_id', $adjustment)
            ->whereBetween('transaction_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->get(['transaction_date', 'amount'])
            ->groupBy(fn ($t) => $t->transaction_date->format('Y-m'))
            ->map(fn ($rows) => (float) $rows->sum('amount'));
        if ($perMonth->isEmpty()) {
            return null;
        }

        $monthly = $perMonth->avg();
        $balance = (float) Account::sum('balance');
        $months = max($balance, 0) / $monthly;

        return [
            'balance' => $balance, 'monthly' => $monthly, 'months' => $months, 'basis' => $perMonth->count(),
            'state' => $months >= self::EMERGENCY_TARGET ? 'safe' : ($months >= self::EMERGENCY_MIN ? 'ok' : 'low'),
        ];
    }

    /**
     * Rekap satu tahun: total, bulan paling boros, kategori terbesar, transaksi terbesar, dan hari mencatat.
     * Penyesuaian saldo tidak dihitung. Null bila tahun itu belum ada transaksi.
     */
    public static function yearRecap(int $year): ?array
    {
        $adjustment = Category::where('name', 'Penyesuaian Saldo')->pluck('id');
        $rows = static::with('category')->whereNotIn('category_id', $adjustment)
            ->whereBetween('transaction_date', ["{$year}-01-01", "{$year}-12-31 23:59:59"])->get();
        if ($rows->isEmpty()) {
            return null;
        }

        $expenses = $rows->where('type', 'expense');
        $income = (float) $rows->where('type', 'income')->sum('amount');
        $expense = (float) $expenses->sum('amount');
        $months = $expenses->groupBy(fn ($t) => $t->transaction_date->month)->map(fn ($m) => (float) $m->sum('amount'));
        $categories = $expenses->groupBy('category_id')->map(fn ($c) => ['category' => $c->first()->category, 'total' => (float) $c->sum('amount')])
            ->sortByDesc('total')->values();
        $prevExpense = (float) static::where('type', 'expense')->whereNotIn('category_id', $adjustment)
            ->whereBetween('transaction_date', [($year - 1).'-01-01', ($year - 1).'-12-31 23:59:59'])->sum('amount');

        return [
            'income' => $income,
            'expense' => $expense,
            'saved' => $income - $expense,
            'savedPct' => $income > 0 ? (int) round(($income - $expense) / $income * 100) : null,
            'prevExpense' => $prevExpense,
            'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => $months[$m] ?? 0.0]),
            'topMonth' => $months->isEmpty() ? null : $months->sortDesc()->keys()->first(),
            'categories' => $categories->take(5),
            'biggest' => $expenses->sortByDesc('amount')->first(),
            'count' => $rows->count(),
            'days' => $rows->map(fn ($t) => $t->transaction_date->toDateString())->unique()->count(),
        ];
    }

    /**
     * Runtutan mencatat: jumlah hari berturut-turut ada transaksi yang dicatat (menurut waktu dicatat, bukan tanggal transaksi).
     * Bila hari ini belum mencatat, runtutan sampai kemarin masih dihitung tapi `today` = false.
     */
    public static function streak(): array
    {
        $days = static::where('created_at', '>=', today()->subDays(400))->pluck('created_at')
            ->map(fn ($d) => $d->toDateString())->unique()->flip();
        $today = $days->has(today()->toDateString());
        $count = 0;
        for ($d = $today ? today() : today()->subDay(); $days->has($d->toDateString()); $d = $d->copy()->subDay()) {
            $count++;
        }

        return ['days' => $count, 'today' => $today];
    }

    /** Tagar di keterangan, mis. "Hotel #LiburanBali" → ['liburanbali' => 'LiburanBali'] */
    public static function tagsIn(?string $text): array
    {
        preg_match_all('/#([\pL\pN_]{2,40})/u', (string) $text, $m);

        return collect($m[1])->mapWithKeys(fn ($t) => [mb_strtolower($t) => $t])->all();
    }

    /**
     * Ringkasan per tagar (acara): total masuk/keluar, jumlah transaksi, dan rentang tanggal, terbaru dulu.
     * Dicocokkan di PHP agar huruf besar/kecil & emoji konsisten di MySQL maupun SQLite.
     */
    public static function events()
    {
        $events = [];
        foreach (static::where('description', 'like', '%#%')->orderBy('transaction_date')->get() as $t) {
            foreach (static::tagsIn($t->description) as $key => $label) {
                $e = $events[$key] ?? ['tag' => $key, 'label' => $label, 'income' => 0.0, 'expense' => 0.0, 'count' => 0, 'first' => $t->transaction_date];
                $e[$t->type] += (float) $t->amount;
                $e['count']++;
                $e['last'] = $t->transaction_date;
                $events[$key] = $e;
            }
        }

        return collect($events)->sortByDesc(fn ($e) => $e['last']->timestamp)->values();
    }

    public static function expenseByCategory(string $start, string $end)
    {
        return static::where('type', 'expense')
            ->whereBetween('transaction_date', [$start, $end])
            ->selectRaw('category_id, SUM(amount) as total')
            ->groupBy('category_id')
            ->pluck('total', 'category_id')
            ->map(fn ($total) => (float) $total);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
