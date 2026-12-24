<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionTemplate extends Model
{
    use BelongsToUser;

    /** Batas favorit per pengguna supaya Beranda tetap ringkas */
    public const MAX = 8;

    protected $fillable = ['user_id', 'account_id', 'category_id', 'type', 'amount', 'description'];

    protected $casts = ['amount' => 'decimal:2'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Nama tombol: keterangan, atau nama kategori bila keterangan kosong */
    public function label(): string
    {
        return $this->description ?: $this->category->name;
    }

    /** Catat transaksi hari ini dari favorit ini */
    public function record(): Transaction
    {
        return Transaction::record($this->only(['account_id', 'category_id', 'type', 'amount', 'description'])
            + ['transaction_date' => now()->toDateString()]);
    }
}
