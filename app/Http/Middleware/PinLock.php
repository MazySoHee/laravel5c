<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Minta PIN lagi setelah lama tidak dipakai atau saat masuk lewat "Ingat saya", seperti aplikasi bank */
class PinLock
{
    public const IDLE_SECONDS = 10 * 60;

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $lastSeen = $session->get('pin_last_seen');

        if (Auth::viaRemember() || ($lastSeen && now()->timestamp - $lastSeen > self::IDLE_SECONDS)) {
            $session->put('pin_locked', true);
        }

        if ($session->get('pin_locked')) {
            if ($request->isMethod('GET')) {
                $session->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('lock');
        }

        $session->put('pin_last_seen', now()->timestamp);

        return $next($request);
    }
}
