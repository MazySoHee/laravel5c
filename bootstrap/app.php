<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Konteks di setiap log error. Sengaja tanpa URL/input: bisa memuat token reset PIN atau data keuangan.
        $exceptions->context(fn () => array_filter([
            'user_id' => auth()->id(),
            'route'   => request()->route()?->getName(),
            'method'  => app()->runningInConsole() ? null : request()->method(),
        ]));

        // Peringatan email untuk error baru; error yang sama (kelas + file + baris) paling sering sekali per jam
        $exceptions->report(function (Throwable $e) {
            $to = config('app.error_alert_email');
            if (! $to || ! Cache::add('error-alert:' . md5(get_class($e) . $e->getFile() . $e->getLine()), true, 3600)) {
                return;
            }
            try {
                Mail::raw(
                    get_class($e) . ': ' . $e->getMessage() . "\n\n" . $e->getFile() . ':' . $e->getLine()
                        . "\nRoute: " . (request()->route()?->getName() ?? '-') . "\nWaktu: " . now()->toDateTimeString()
                        . "\n\nRincian lengkap ada di storage/logs.",
                    fn ($m) => $m->to($to)->subject('[' . config('app.name') . '] Error: ' . class_basename($e)),
                );
            } catch (Throwable) {
                // Email gagal tidak boleh memicu error baru; error aslinya tetap tercatat di log
            }
        });
    })->create();
