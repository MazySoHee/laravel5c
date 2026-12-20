<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Koin keluar/masuk di wallet yang dipantau, hasil sinkronisasi dari blockchain */
class WalletMovement extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'wallet_address_id', 'signature', 'coin', 'amount', 'failed', 'occurred_at'];

    protected $casts = [
        'amount'      => 'decimal:10',
        'failed'      => 'boolean',
        'occurred_at' => 'datetime',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(WalletAddress::class, 'wallet_address_id');
    }
}
