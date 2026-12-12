<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Catat transaksi berulang yang jatuh tempo. Di server, jalankan `php artisan schedule:run` tiap menit lewat cron.
Artisan::command('sakuria:recurring', function () {
    $count = 0;
    App\Models\RecurringTransaction::where('next_run_on', '<=', today())->each(function ($item) use (&$count) {
        $count += $item->runDue();
    });
    $this->info("{$count} transaksi berulang dicatat.");
})->purpose('Catat transaksi berulang yang jatuh tempo');

Illuminate\Support\Facades\Schedule::command('sakuria:recurring')->dailyAt('00:10');
