<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

/** Target tabungan: catatan progres saja, tidak memindahkan saldo kartu */
class SavingsGoal extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'name', 'target_amount', 'saved_amount', 'target_date'];

    protected $casts = [
        'target_amount' => 'decimal:2',
        'saved_amount'  => 'decimal:2',
        'target_date'   => 'date',
    ];

    public function pct(): int
    {
        return (int) min(100, floor((float) $this->saved_amount / (float) $this->target_amount * 100));
    }

    public function remaining(): float
    {
        return max(0, (float) $this->target_amount - (float) $this->saved_amount);
    }

    /** Setoran per bulan agar target tercapai tepat waktu; null jika tanpa tenggat atau sudah tercapai */
    public function monthlyNeeded(): ?float
    {
        if (! $this->target_date || $this->remaining() <= 0) {
            return null;
        }
        // Bulan tersisa termasuk bulan ini; tenggat yang sudah lewat dihitung 1 bulan
        $months = max(1, (int) now()->startOfMonth()->diffInMonths($this->target_date->copy()->startOfMonth()) + 1);

        return ceil($this->remaining() / $months);
    }
}
