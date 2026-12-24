<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class Passkey extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'credential_id', 'public_key', 'sign_count', 'name', 'last_used_at'];

    protected $hidden = ['public_key'];

    protected $casts = ['last_used_at' => 'datetime', 'sign_count' => 'integer'];

    /** Nama perangkat singkat dari user agent, mis. "Chrome di Android" */
    public static function deviceName(?string $agent): string
    {
        $agent ??= '';
        $os = collect(['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'Mac', 'Linux' => 'Linux'])
            ->first(fn ($label, $needle) => str_contains($agent, $needle)) ?? 'perangkat';
        $browser = collect(['Edg/' => 'Edge', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'])
            ->first(fn ($label, $needle) => str_contains($agent, $needle)) ?? 'Browser';

        return "$browser di $os";
    }
}
