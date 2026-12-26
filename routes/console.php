<?php

use App\Models\PriceAlert;
use App\Models\RecurringTransaction;
use App\Models\Subscription;
use App\Models\Transaction;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Catat transaksi berulang yang jatuh tempo. Di server, jalankan `php artisan schedule:run` tiap menit lewat cron.
Artisan::command('sakuria:recurring', function () {
    $count = 0;
    RecurringTransaction::where('next_run_on', '<=', today())->each(function ($item) use (&$count) {
        $count += $item->runDue();
    });
    $this->info("{$count} transaksi berulang dicatat.");
})->purpose('Catat transaksi berulang yang jatuh tempo');

Schedule::command('sakuria:recurring')->dailyAt('00:10');

// Langganan: catat tagihan yang jatuh tempo, lalu kirim pengingat untuk tagihan beberapa hari lagi
Artisan::command('sakuria:subscriptions', function () {
    $charged = 0;
    Subscription::where('next_billing_on', '<=', today())->each(function ($item) use (&$charged) {
        $charged += $item->runDue();
    });

    // Satu email per pengguna, hanya ke email terverifikasi
    $due = Subscription::with('user')
        ->whereDate('next_billing_on', today()->addDays(Subscription::REMIND_DAYS))
        ->get()->groupBy('user_id');
    $sent = 0;
    foreach ($due as $items) {
        $user = $items->first()->user;
        if (! $user->hasVerifiedEmail()) {
            continue;
        }
        $lines = $items->map(fn ($s) => "- {$s->name}: Rp ".number_format($s->amount, 0, ',', '.'))->join("\n");
        try {
            Mail::raw(
                "Halo {$user->name},\n\nLangganan berikut akan ditagih ".Subscription::REMIND_DAYS.' hari lagi, '
                .'tanggal '.today()->addDays(Subscription::REMIND_DAYS)->translatedFormat('j F Y').":\n\n{$lines}\n\n"
                ."Pastikan saldomu cukup, atau hentikan langganan yang tidak dipakai lagi:\n".route('subscriptions.index'),
                fn ($m) => $m->to($user->email)->subject('Pengingat tagihan langganan Sakuria')
            );
            $sent++;
        } catch (Throwable $e) {
            report($e); // satu email gagal tidak boleh menghentikan pengingat pengguna lain
        }
    }

    $this->info("{$charged} tagihan langganan dicatat, {$sent} email pengingat dikirim.");
})->purpose('Catat tagihan langganan dan kirim pengingat');

Schedule::command('sakuria:subscriptions')->dailyAt('07:00');

// Backup database harian ke disk privat (storage/app/private/backups), menyimpan 7 file terbaru.
// Pulihkan MySQL dengan: mysql -u root nama_database < file.sql (jangan menyalin folder data MySQL).
Artisan::command('sakuria:backup', function () {
    $name = config('database.default');
    $db = config("database.connections.{$name}");
    $dir = Storage::disk('local')->path('backups');
    File::ensureDirectoryExists($dir);
    $base = $dir.DIRECTORY_SEPARATOR.'sakuria-'.now()->format('Y-m-d-His');

    if (in_array($db['driver'], ['mysql', 'mariadb'])) {
        $file = "{$base}.sql";
        // Password lewat variabel lingkungan, bukan argumen, agar tidak terlihat di daftar proses
        $result = Process::env(['MYSQL_PWD' => (string) $db['password']])->timeout(300)->run([
            $db['dump_binary'], '--host='.$db['host'], '--port='.$db['port'], '--user='.$db['username'],
            '--single-transaction', '--default-character-set=utf8mb4', '--result-file='.$file, $db['database'],
        ]);
        if ($result->failed()) {
            File::delete($file); // file setengah jadi lebih berbahaya daripada tidak ada
            $this->error('Backup gagal: '.trim($result->errorOutput()));

            return 1;
        }
    } elseif ($db['driver'] === 'sqlite' && is_file($db['database'])) {
        $file = "{$base}.sqlite";
        File::copy($db['database'], $file);
    } else {
        $this->error("Driver database '{$db['driver']}' belum didukung untuk backup.");

        return 1;
    }

    $old = collect(File::files($dir))->filter(fn ($f) => str_starts_with($f->getFilename(), 'sakuria-'))
        ->sortByDesc(fn ($f) => $f->getFilename())->slice(7);
    $old->each(fn ($f) => File::delete($f->getPathname()));

    $this->info('Backup tersimpan: '.$file.($old->isEmpty() ? '' : " ({$old->count()} backup lama dihapus)"));
})->purpose('Backup database ke storage/app/private/backups');

Schedule::command('sakuria:backup')->dailyAt('02:00');

// Peringatan harga koin: tandai yang tercapai, lalu kirim email ke pemilik yang emailnya terverifikasi
Artisan::command('sakuria:price-alerts', function () {
    $hit = PriceAlert::check(PriceAlert::withoutGlobalScopes()->with('user')->whereNull('triggered_at')->get());
    $sent = 0;
    foreach ($hit->groupBy('user_id') as $items) {
        $user = $items->first()->user;
        if (! $user->hasVerifiedEmail()) {
            continue;
        }
        try {
            Mail::raw(
                "Halo {$user->name},\n\nPeringatan harga berikut sudah tercapai:\n\n".$items->map(fn ($a) => '- '.$a->label())->join("\n")
                ."\n\nLihat harganya:\n".route('crypto.coin', $items->first()->coin),
                fn ($m) => $m->to($user->email)->subject('Peringatan harga crypto Sakuria')
            );
            $sent++;
        } catch (Throwable $e) {
            report($e);
        }
    }
    $this->info("{$hit->count()} peringatan tercapai, {$sent} email dikirim.");
})->purpose('Periksa peringatan harga koin');

Schedule::command('sakuria:price-alerts')->everyFiveMinutes();

// Hapus permanen transaksi yang sudah lewat batas waktu urungkan (beserta foto struknya)
Schedule::command('model:prune', ['--model' => [Transaction::class]])->everyTenMinutes();
