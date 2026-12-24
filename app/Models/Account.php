<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Account extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'name', 'balance', 'type', 'color'];

    /**
     * Warna kartu: [nama, gradasi awal, gradasi akhir].
     * Semua cukup gelap agar teks putih di atasnya tetap terbaca.
     */
    public const COLORS = [
        'ocean' => ['Laut', '#0369A1', '#1E3A8A'],
        'sunset' => ['Senja', '#C2410C', '#7C2D12'],
        'royal' => ['Ungu', '#6D28D9', '#3B0764'],
        'forest' => ['Hutan', '#047857', '#064E3B'],
        'berry' => ['Beri', '#BE185D', '#701A75'],
        'gold' => ['Emas', '#B45309', '#713F12'],
        'teal' => ['Toska', '#0F766E', '#134E4A'],
        'night' => ['Malam', '#334155', '#020617'],
    ];

    /** Warna bawaan jika pengguna tidak memilih */
    public const DEFAULT_COLORS = ['cash' => 'forest', 'bank' => 'ocean', 'e-wallet' => 'sunset'];

    public const TYPE_LABELS = ['cash' => 'Cash', 'bank' => 'Bank', 'e-wallet' => 'E-Wallet'];

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** Gradasi kartu sebagai CSS custom property */
    public function cardStyle(): string
    {
        [, $from, $to] = self::COLORS[$this->color] ?? self::COLORS['ocean'];

        return "--c1: {$from}; --c2: {$to};";
    }

    /**
     * Ringkasan bulan ini: saldo awal bulan, uang masuk, uang keluar.
     * Masuk/keluar termasuk transfer, karena keduanya mengubah saldo akun ini.
     * Saldo awal dihitung mundur dari saldo sekarang; akurat karena perubahan saldo manual
     * dicatat sebagai transaksi "Penyesuaian Saldo".
     */
    public function monthSummary(): array
    {
        $start = now()->startOfMonth()->toDateString();

        $tx = $this->transactions()->where('transaction_date', '>=', $start)
            ->selectRaw('type, SUM(amount) as total')->groupBy('type')->pluck('total', 'type');
        $transferIn = (float) Transfer::where('to_account_id', $this->id)->where('transfer_date', '>=', $start)->sum('amount');
        $transferOut = (float) Transfer::where('from_account_id', $this->id)->where('transfer_date', '>=', $start)->sum('amount');

        $in = (float) ($tx['income'] ?? 0) + $transferIn;
        $out = (float) ($tx['expense'] ?? 0) + $transferOut;
        $startBalance = (float) $this->balance - $in + $out;
        $available = $startBalance + $in;

        return [
            'start' => $startBalance,
            'in' => $in,
            'out' => $out,
            'usedPct' => $available > 0 ? (int) min(100, round($out / $available * 100)) : ($out > 0 ? 100 : 0),
        ];
    }

    /**
     * Total saldo semua akun pada akhir hari $at: saldo sekarang dikurangi transaksi sesudahnya.
     * Transfer antarakun sendiri tidak mengubah total, jadi tidak perlu dihitung.
     * shortcut: saldo awal akun baru dianggap sudah ada sejak dulu; catat transaksi saldo awal bila riwayat perlu tepat.
     */
    public static function totalAt(Carbon $at): float
    {
        $after = Transaction::where('transaction_date', '>', $at->toDateString().' 23:59:59')
            ->selectRaw('type, SUM(amount) as total')->groupBy('type')->pluck('total', 'type');

        return (float) static::sum('balance') - (float) ($after['income'] ?? 0) + (float) ($after['expense'] ?? 0);
    }
}
