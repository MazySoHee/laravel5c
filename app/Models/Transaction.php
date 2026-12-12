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
