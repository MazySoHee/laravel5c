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

// Langganan: catat tagihan yang jatuh tempo, lalu kirim pengingat untuk tagihan beberapa hari lagi
Artisan::command('sakuria:subscriptions', function () {
    $charged = 0;
    App\Models\Subscription::where('next_billing_on', '<=', today())->each(function ($item) use (&$charged) {
        $charged += $item->runDue();
    });

    // Satu email per pengguna, hanya ke email terverifikasi
    $due = App\Models\Subscription::with('user')
        ->whereDate('next_billing_on', today()->addDays(App\Models\Subscription::REMIND_DAYS))
        ->get()->groupBy('user_id');
    $sent = 0;
    foreach ($due as $items) {
        $user = $items->first()->user;
        if (! $user->hasVerifiedEmail()) {
            continue;
        }
        $lines = $items->map(fn ($s) => "- {$s->name}: Rp " . number_format($s->amount, 0, ',', '.'))->join("\n");
        try {
            Illuminate\Support\Facades\Mail::raw(
                "Halo {$user->name},\n\nLangganan berikut akan ditagih " . App\Models\Subscription::REMIND_DAYS . ' hari lagi, '
                . 'tanggal ' . today()->addDays(App\Models\Subscription::REMIND_DAYS)->translatedFormat('j F Y') . ":\n\n{$lines}\n\n"
                . "Pastikan saldomu cukup, atau hentikan langganan yang tidak dipakai lagi:\n" . route('subscriptions.index'),
                fn ($m) => $m->to($user->email)->subject('Pengingat tagihan langganan Sakuria')
            );
            $sent++;
        } catch (\Throwable $e) {
            report($e); // satu email gagal tidak boleh menghentikan pengingat pengguna lain
        }
    }

    $this->info("{$charged} tagihan langganan dicatat, {$sent} email pengingat dikirim.");
})->purpose('Catat tagihan langganan dan kirim pengingat');

Illuminate\Support\Facades\Schedule::command('sakuria:subscriptions')->dailyAt('07:00');
