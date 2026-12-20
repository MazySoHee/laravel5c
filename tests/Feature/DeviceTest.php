<?php

namespace Tests\Feature;

use App\Http\Controllers\DeviceController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use RefreshDatabase;

    private const ANDROID = 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

    private const WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Edg/131.0';

    private function addSession(string $id, ?int $userId, string $agent, int $minutesAgo = 0): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $userId, 'ip_address' => '10.0.0.'.strlen($id), 'user_agent' => $agent,
            'payload' => '', 'last_activity' => now()->subMinutes($minutesAgo)->timestamp,
        ]);
    }

    public function test_lists_only_own_devices_and_logs_out_the_others(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['remember_token' => 'token-lama']);
        $other = User::factory()->create(['phone' => '089999999996']);
        $current = str_repeat('a', 40); // ID session valid: 40 karakter alfanumerik
        $this->actingAs($user)->withCookie(config('session.cookie'), $current);

        $this->addSession($current, $user->id, self::WINDOWS);
        $this->addSession('hp-lama', $user->id, self::ANDROID, 30);
        $this->addSession('milik-orang', $other->id, 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari/604.1');

        $this->get(route('devices.index'))->assertOk()
            ->assertSee('Edge di Windows')->assertSee('Perangkat ini')
            ->assertSee('Chrome di Android')
            ->assertDontSee('iPhone');

        $this->delete(route('devices.destroy-others'), ['devices_pin' => '000000'])->assertSessionHasErrors('devices_pin');
        $this->assertSame(3, DB::table('sessions')->count());

        $this->delete(route('devices.destroy-others'), ['devices_pin' => '123456'])->assertSessionHas('success', '1 perangkat lain sudah dikeluarkan.');
        $this->assertEqualsCanonicalizing([$current, 'milik-orang'], DB::table('sessions')->pluck('id')->all());
        $this->assertNotSame('token-lama', $user->fresh()->remember_token); // cookie "Ingat saya" lama tidak berlaku
        $this->assertAuthenticatedAs($user);
    }

    public function test_page_explains_when_sessions_are_not_in_database(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('devices.index'))->assertOk()->assertSee('Daftar perangkat tidak tersedia');
    }

    public function test_describes_common_user_agents(): void
    {
        $this->assertSame('Chrome di Android', DeviceController::describe(self::ANDROID));
        $this->assertSame('Edge di Windows', DeviceController::describe(self::WINDOWS));
        $this->assertSame('Safari di iPhone/iPad', DeviceController::describe('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Version/17.0 Mobile Safari/604.1'));
        $this->assertSame('Browser tidak dikenal', DeviceController::describe(''));
    }
}
