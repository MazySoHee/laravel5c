<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TimezoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_early_morning_wita_is_still_today(): void
    {
        // 01:30 WITA = 17:30 UTC hari sebelumnya; dulu (UTC) form akan mengisi tanggal kemarin
        $this->travelTo(Carbon::parse('2026-12-20 01:30', 'Asia/Makassar'));
        $this->assertSame('Asia/Makassar', config('app.timezone'));
        $this->assertSame('2026-12-20', today()->toDateString());

        $this->actingAs(User::factory()->create());
        $this->get(route('transactions.create'))->assertOk()->assertSee('value="2026-12-20"', false);

        // Tanggal 1 dini hari sudah masuk bulan baru
        $this->travelTo(Carbon::parse('2027-01-01 03:00', 'Asia/Makassar'));
        $this->assertSame('2027-01', now()->format('Y-m'));
    }

    public function test_migration_shifts_old_utc_timestamps_by_eight_hours_and_back(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['created_at' => '2026-12-12 09:51:21', 'email_verified_at' => null]);
        $migration = require database_path('migrations/2026_12_24_000000_shift_timestamps_to_wita.php');

        $migration->down();
        $this->assertSame('2026-12-12 01:51:21', DB::table('users')->value('created_at'));
        $this->assertNull(DB::table('users')->value('email_verified_at')); // null tetap null

        $migration->up();
        $this->assertSame('2026-12-12 09:51:21', DB::table('users')->value('created_at'));
        $this->assertSame(0, Transaction::count()); // tabel kosong aman
    }
}
