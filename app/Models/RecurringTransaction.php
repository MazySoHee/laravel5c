<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RecurringTransaction extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'account_id', 'category_id', 'type', 'amount', 'description', 'day_of_month', 'next_run_on', 'installments', 'remaining'];

    protected $casts = [
        'amount' => 'decimal:2',
        'next_run_on' => 'date',
        'installments' => 'integer',
        'remaining' => 'integer',
    ];

    /** Jadwal pertama: tanggal itu bulan ini, atau bulan depan jika sudah lewat */
    public static function firstRunFor(int $day, ?Carbon $today = null): Carbon
    {
        $today ??= today();
        $run = $today->copy()->day($day);

        return $run->lt($today) ? $run->addMonthNoOverflow() : $run;
    }

    /** Semua tanggal jadwal yang belum dicatat dalam rentang [$from, $to] (sama dengan cara runDue memajukan jadwal) */
    public function occurrencesIn(Carbon $from, Carbon $to): array
    {
        $dates = [];
        $left = $this->remaining ?? PHP_INT_MAX; // cicilan berhenti setelah pembayaran terakhir
        for ($d = $this->next_run_on->copy(); $d->lte($to) && count($dates) < 40 && $left > 0; $d = $d->copy()->addMonthNoOverflow()->day($this->day_of_month), $left--) {
            if ($d->gte($from)) {
                $dates[] = $d->copy();
            }
        }

        return $dates;
    }

    /** Catat semua jadwal yang sudah jatuh tempo (termasuk yang terlewat), lalu majukan ke bulan berikutnya */
    public function runDue(?Carbon $today = null): int
    {
        $today ??= today();
        $count = 0;

        while ($this->next_run_on->lte($today) && $this->remaining !== 0) {
            DB::transaction(function () {
                Transaction::record([
                    'user_id' => $this->user_id,
                    'account_id' => $this->account_id,
                    'category_id' => $this->category_id,
                    'type' => $this->type,
                    'amount' => $this->amount,
                    'description' => $this->description,
                    'transaction_date' => $this->next_run_on->toDateString(),
                ]);
                $this->next_run_on = $this->next_run_on->copy()->addMonthNoOverflow()->day($this->day_of_month);
                if ($this->remaining !== null) {
                    $this->remaining--;
                }
                $this->save();
            });
            $count++;
        }
        // Cicilan lunas: jadwal selesai, transaksi yang sudah tercatat tetap ada
        if ($this->remaining === 0) {
            $this->delete();
        }

        return $count;
    }

    /** Tanggal pembayaran cicilan terakhir; null untuk transaksi berulang tanpa batas */
    public function lastRunOn(): ?Carbon
    {
        if (! $this->remaining) {
            return null;
        }
        $d = $this->next_run_on->copy();
        for ($i = 1; $i < $this->remaining; $i++) {
            $d = $d->addMonthNoOverflow()->day($this->day_of_month);
        }

        return $d;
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
