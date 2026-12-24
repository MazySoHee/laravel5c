<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Utang/piutang: catatan saja, tidak memindahkan saldo kartu */
class Debt extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'type', 'person', 'amount', 'due_date', 'note', 'paid_at'];

    protected $casts = [
        'amount' => 'decimal:2',
        'due_date' => 'date',
        'paid_at' => 'datetime',
    ];

    public function isOverdue(): bool
    {
        return ! $this->paid_at && $this->due_date && $this->due_date->lt(today());
    }

    /** Total utang (payable) dan piutang (receivable) yang belum lunas pada akhir hari $at */
    public static function openAt(Carbon $at): array
    {
        $end = $at->copy()->endOfDay();
        $open = static::where('created_at', '<=', $end)
            ->where(fn ($q) => $q->whereNull('paid_at')->orWhere('paid_at', '>', $end))->get(['type', 'amount']);

        return [
            'payable' => (float) $open->where('type', 'payable')->sum('amount'),
            'receivable' => (float) $open->where('type', 'receivable')->sum('amount'),
        ];
    }
}
