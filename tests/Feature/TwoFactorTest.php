<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890", vektor uji RFC 6238

    private function now(): string
    {
        return Totp::code(self::SECRET, intdiv(now()->timestamp, 30));
    }

    private function userWith2fa(array $codes = ['aaaaa-11111', 'bbbbb-22222']): User
    {
        $user = User::factory()->create(['phone' => '081200000001']);
        $user->forceFill([
            'two_factor_secret' => self::SECRET,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    public function test_totp_matches_rfc_6238_vector(): void
    {
        $this->assertSame('287082', Totp::code(self::SECRET, 1)); // T=59 detik
        $this->assertSame(32, strlen(Totp::secret()));
        $this->assertNotSame(Totp::secret(), Totp::secret());
    }

    public function test_setup_requires_pin_and_correct_code_then_shows_recovery_codes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('two-factor.start'), ['tfa_pin' => '000000'])->assertSessionHasErrors('tfa_pin');
        $this->post(route('two-factor.start'), ['tfa_pin' => '123456'])->assertSessionHas('two_factor_setup');
        $secret = session('two_factor_setup');
        $this->get(route('profile'))->assertOk()->assertSee('data:image/svg+xml', false)->assertSee(trim(chunk_split($secret, 4, ' ')));

        $this->post(route('two-factor.confirm'), ['tfa_code' => '000000'])->assertSessionHasErrors('tfa_code');
        $this->assertNull($user->fresh()->two_factor_confirmed_at);

        $this->post(route('two-factor.confirm'), ['tfa_code' => Totp::code($secret, intdiv(now()->timestamp, 30))])
            ->assertSessionHas('recovery_codes');
        $user->refresh();
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $this->assertStringNotContainsString($secret, $user->getRawOriginal('two_factor_secret')); // terenkripsi di DB
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
    }

    public function test_login_requires_code_after_pin(): void
    {
        $user = $this->userWith2fa();

        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->post(route('two-factor.challenge'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.challenge'), ['code' => $this->now()])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_code_cannot_be_replayed_and_challenge_needs_pin_first(): void
    {
        $user = $this->userWith2fa();
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));

        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456']);
        $this->post(route('two-factor.challenge'), ['code' => $this->now()]);
        $this->post(route('logout'));

        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456']);
        $this->post(route('two-factor.challenge'), ['code' => $this->now()])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_recovery_code_works_once(): void
    {
        $user = $this->userWith2fa();

        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456']);
        $this->post(route('two-factor.challenge'), ['code' => ' AAAAA-11111 '])->assertRedirect(route('dashboard'));
        $this->assertSame(['bbbbb-22222'], $user->fresh()->two_factor_recovery_codes);
        $this->post(route('logout'));

        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456']);
        $this->post(route('two-factor.challenge'), ['code' => 'aaaaa-11111'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_too_many_wrong_codes_or_timeout_sends_back_to_login(): void
    {
        $user = $this->userWith2fa();

        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456']);
        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('two-factor.challenge'), ['code' => "salah-{$i}"])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.challenge'), ['code' => 'salah-5'])->assertRedirect(route('login'));
        $this->assertNull(session('two_factor_login')); // PIN harus dimasukkan ulang
        $this->assertGuest();

        $this->travel(2)->minutes(); // kuota throttle per menit pulih
        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456']);
        $this->travel(6)->minutes();
        $this->post(route('two-factor.challenge'), ['code' => $this->now()])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_other_users_code_does_not_work(): void
    {
        $user = $this->userWith2fa();
        $other = User::factory()->create(['phone' => '089999999996']);
        $otherSecret = Totp::secret();
        $other->forceFill(['two_factor_secret' => $otherSecret, 'two_factor_recovery_codes' => ['ccccc-33333'], 'two_factor_confirmed_at' => now()])->save();

        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456']);
        $this->post(route('two-factor.challenge'), ['code' => 'ccccc-33333'])->assertSessionHasErrors('code');
        $otherCode = Totp::code($otherSecret, intdiv(now()->timestamp, 30));
        if ($otherCode !== $this->now()) {
            $this->post(route('two-factor.challenge'), ['code' => $otherCode])->assertSessionHasErrors('code');
        }
        $this->assertGuest();
    }

    public function test_regenerate_recovery_codes_requires_pin_and_replaces_old_ones(): void
    {
        $user = $this->userWith2fa();
        $this->actingAs($user);

        $this->post(route('two-factor.codes'), ['tfa_codes_pin' => '000000'])->assertSessionHasErrors('tfa_codes_pin');
        $this->assertSame(['aaaaa-11111', 'bbbbb-22222'], $user->fresh()->two_factor_recovery_codes);

        $this->post(route('two-factor.codes'), ['tfa_codes_pin' => '123456'])->assertSessionHas('recovery_codes');
        $codes = $user->fresh()->two_factor_recovery_codes;
        $this->assertCount(8, $codes);
        $this->assertNotContains('aaaaa-11111', $codes);
        $this->get(route('profile'))->assertSee($codes[0]);
    }

    public function test_disable_requires_pin(): void
    {
        $user = $this->userWith2fa();
        $this->actingAs($user);

        $this->delete(route('two-factor.destroy'), ['tfa_off_pin' => '000000'])->assertSessionHasErrors('tfa_off_pin');
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);

        $this->delete(route('two-factor.destroy'), ['tfa_off_pin' => '123456'])->assertSessionHas('success');
        $this->assertNull($user->fresh()->two_factor_secret);

        $this->post(route('logout'));
        $this->post(route('login'), ['phone' => $user->phone, 'pin' => '123456'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }
}
