<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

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
}
