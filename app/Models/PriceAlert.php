<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peringatan saat harga koin naik ke atau turun ke harga tertentu (sekali kena, lalu berhenti) */
class PriceAlert extends Model
{
    use BelongsToUser;

    public const MAX = 10;

    protected $fillable = ['user_id', 'coin', 'direction', 'price', 'triggered_at'];

    protected $casts = [
        'price' => 'decimal:2',
        'triggered_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hits(?float $price): bool
    {
        return $price !== null && ($this->direction === 'above' ? $price >= (float) $this->price : $price <= (float) $this->price);
    }

    public function label(): string
    {
        return CryptoHolding::COINS[$this->coin][0].($this->direction === 'above' ? ' naik ke ' : ' turun ke ').'Rp '.number_format($this->price, 0, ',', '.');
    }

    /** Tandai peringatan aktif yang sudah tercapai; mengembalikan yang baru saja kena */
    public static function check($alerts)
    {
        if ($alerts->isEmpty()) {
            return $alerts;
        }
        $prices = CryptoHolding::prices()['idr'];

        return $alerts->filter(fn ($a) => $a->hits($prices[$a->coin] ?? null))
            ->each(fn ($a) => $a->update(['triggered_at' => now()]))->values();
    }
}
