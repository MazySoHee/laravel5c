<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kiriman Rupiah atau crypto antar pengguna. Tanpa BelongsToUser: data ini milik dua pihak. */
class UserTransfer extends Model
{
    protected $fillable = ['sender_id', 'recipient_id', 'coin', 'amount', 'note', 'network', 'to_address', 'tx_signature'];

    protected $casts = ['amount' => 'decimal:10'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /** Tautan ke Solana Explorer untuk kiriman on-chain; null untuk catatan */
    public function explorerUrl(): ?string
    {
        if (! $this->tx_signature) {
            return null;
        }

        return 'https://explorer.solana.com/tx/' . $this->tx_signature . ($this->network === 'mainnet' ? '' : '?cluster=' . $this->network);
    }

    /** Nama yang aman ditampilkan ke orang lain: kata pertama + inisial, mis. "Budi S." */
    public static function maskName(?string $name): string
    {
        if ($name === null) {
            return 'Pengguna dihapus';
        }
        $words = preg_split('/\s+/', trim($name));

        return array_shift($words) . collect($words)->map(fn ($w) => ' ' . mb_substr($w, 0, 1) . '.')->join('');
    }
}
