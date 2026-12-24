<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Langganan (Netflix, Spotify, iCloud, ...): dicatat otomatis sebagai pengeluaran saat jatuh tempo */
class Subscription extends Model
{
    use BelongsToUser;

    public const CYCLES = ['monthly' => 'Bulanan', 'yearly' => 'Tahunan'];

    /** Pengingat email dikirim sekian hari sebelum tagihan */
    public const REMIND_DAYS = 3;

    protected $fillable = ['user_id', 'account_id', 'category_id', 'name', 'amount', 'cycle', 'billing_day', 'next_billing_on'];

    protected $casts = [
        'amount' => 'decimal:2',
        'next_billing_on' => 'date',
    ];

    /** Biaya rata-rata per bulan: langganan tahunan dibagi 12 */
    public function monthlyCost(): float
    {
        return $this->cycle === 'yearly' ? (float) $this->amount / 12 : (float) $this->amount;
    }

    /** Semua tanggal tagihan yang belum dicatat dalam rentang [$from, $to] */
    public function occurrencesIn(Carbon $from, Carbon $to): array
    {
        $dates = [];
        for ($d = $this->next_billing_on->copy(); $d->lte($to) && count($dates) < 40; $d = $this->nextAfter($d)) {
            if ($d->gte($from)) {
                $dates[] = $d->copy();
            }
        }

        return $dates;
    }

    /** Tanggal tagihan berikutnya setelah $date, kembali ke billing_day bila bulannya cukup panjang */
    public function nextAfter(Carbon $date): Carbon
    {
        $next = $date->copy()->startOfMonth()->addMonths($this->cycle === 'yearly' ? 12 : 1);

        return $next->day(min($this->billing_day, $next->daysInMonth));
    }

    /** Catat semua tagihan yang sudah jatuh tempo (termasuk yang terlewat), lalu majukan jadwalnya */
    public function runDue(?Carbon $today = null): int
    {
        $today ??= today();
        $count = 0;

        while ($this->next_billing_on->lte($today)) {
            DB::transaction(function () {
                Transaction::record([
                    'user_id' => $this->user_id,
                    'account_id' => $this->account_id,
                    'category_id' => $this->category_id,
                    'type' => 'expense',
                    'amount' => $this->amount,
                    'description' => 'Langganan '.$this->name,
                    'transaction_date' => $this->next_billing_on->toDateString(),
                ]);
                $this->next_billing_on = $this->nextAfter($this->next_billing_on);
                $this->save();
            });
            $count++;
        }

        return $count;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
