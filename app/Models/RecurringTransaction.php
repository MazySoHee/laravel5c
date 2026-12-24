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

    protected $fillable = ['user_id', 'account_id', 'category_id', 'type', 'amount', 'description', 'day_of_month', 'next_run_on'];

    protected $casts = [
        'amount' => 'decimal:2',
        'next_run_on' => 'date',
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
        for ($d = $this->next_run_on->copy(); $d->lte($to) && count($dates) < 40; $d = $d->copy()->addMonthNoOverflow()->day($this->day_of_month)) {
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

        while ($this->next_run_on->lte($today)) {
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
}
