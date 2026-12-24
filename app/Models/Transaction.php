<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Transaction extends Model
{
    use BelongsToUser;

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

    /** Pengaruh transaksi ke saldo: income = +amount, expense = -amount */
    public static function delta(string $type, $amount): float
    {
        return $type === 'income' ? (float) $amount : -(float) $amount;
    }

    /**
     * Total pengeluaran per kategori dalam rentang tanggal: [category_id => total].
     */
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
