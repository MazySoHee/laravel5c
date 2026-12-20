<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Perangkat yang sedang masuk (dari tabel sessions) dan tombol keluarkan perangkat lain */
class DeviceController extends Controller
{
    public function index(Request $request)
    {
        $tracked = config('session.driver') === 'database';
        $devices = ! $tracked ? collect() : $this->sessions($request)->orderByDesc('last_activity')->get()
            ->map(fn ($s) => (object) [
                'current' => $s->id === $request->session()->getId(),
                'name' => self::describe((string) $s->user_agent),
                'ip' => $s->ip_address,
                'last' => Carbon::createFromTimestamp($s->last_activity),
            ])
            ->sortByDesc('current'); // perangkat ini selalu paling atas

        return view('devices.index', compact('devices', 'tracked'));
    }

    public function destroyOthers(Request $request)
    {
        $request->validate(['devices_pin' => ['required', 'current_password']], [
            'devices_pin.required' => 'Masukkan PIN untuk mengeluarkan perangkat lain.',
            'devices_pin.current_password' => 'PIN salah.',
        ]);

        $count = $this->sessions($request)->where('id', '!=', $request->session()->getId())->delete();
        // Token "Ingat saya" diganti agar perangkat lain tidak bisa masuk lagi lewat cookie lamanya
        $request->user()->setRememberToken(Str::random(60));
        $request->user()->save();

        return back()->with('success', $count ? "{$count} perangkat lain sudah dikeluarkan." : 'Tidak ada perangkat lain yang masuk.');
    }

    private function sessions(Request $request)
    {
        // Tabel sessions bukan model BelongsToUser, jadi difilter ke pengguna ini secara eksplisit
        return DB::table(config('session.table'))->where('user_id', $request->user()->id);
    }

    /** Nama perangkat yang mudah dibaca dari user agent, mis. "Chrome di Android" */
    public static function describe(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser tidak dikenal',
        };
        $os = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iPhone/iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? "{$browser} di {$os}" : $browser;
    }
}
