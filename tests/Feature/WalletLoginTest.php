<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletLoginTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    /** Pasangan kunci ed25519 sungguhan: [alamat base58, secret key] */
    private function wallet(): array
    {
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);

        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $n = '0';
        foreach (str_split($pub) as $byte) {
            $n = bcadd(bcmul($n, '256'), (string) ord($byte));
        }
        $out = '';
        while (bccomp($n, '0') > 0) {
            $out = $alphabet[(int) bcmod($n, '58')].$out;
            $n = bcdiv($n, '58', 0);
        }

        return [str_repeat('1', strspn($pub, "\0")).$out, sodium_crypto_sign_secretkey($kp)];
    }

    /** Minta pesan dari server lalu tandatangani seperti wallet */
    private function sign(string $purpose, string $address, string $secret): string
    {
        $message = $this->postJson(route('wallet.challenge'), ['address' => $address, 'purpose' => $purpose])->assertOk()->json('message');
        $this->assertStringContainsString($address, $message);

        return base64_encode(sodium_crypto_sign_detached($message, $secret));
    }

    private function link(string $address, string $secret, string $pin = '123456')
    {
        return $this->postJson(route('wallet.link'), ['address' => $address, 'signature' => $this->sign('link', $address, $secret), 'pin' => $pin]);
    }

    public function test_link_then_login_with_wallet(): void
    {
        [$address, $secret] = $this->wallet();

        $this->actingAs($this->user);
        $this->link($address, $secret, '000000')->assertStatus(422)->assertJsonValidationErrors('pin');
        $this->link($address, $secret)->assertOk()->assertJson(['redirect' => route('profile')]);
        $this->assertSame($address, $this->user->fresh()->solana_address);
        $this->get(route('profile'))->assertSee('Tertaut');

        $this->post(route('logout'));
        $this->assertGuest();

        $this->postJson(route('wallet.login'), ['address' => $address, 'signature' => $this->sign('login', $address, $secret)])
            ->assertOk()->assertJson(['redirect' => route('dashboard')]);
        $this->assertAuthenticatedAs($this->user);
        $this->get(route('dashboard'))->assertOk(); // tidak tertahan layar kunci PIN
    }

    public function test_wallet_login_still_asks_two_factor_code(): void
    {
        [$address, $secret] = $this->wallet();
        $totp = Totp::secret();
        $this->user->forceFill(['solana_address' => $address, 'two_factor_secret' => $totp, 'two_factor_confirmed_at' => now()])->save();

        $this->postJson(route('wallet.login'), ['address' => $address, 'signature' => $this->sign('login', $address, $secret)])
            ->assertOk()->assertJson(['redirect' => route('two-factor.challenge')]);
        $this->assertGuest();

        $this->post(route('two-factor.challenge'), ['code' => Totp::code($totp, intdiv(now()->timestamp, 30))])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_rejects_forged_replayed_expired_and_wrong_purpose_signatures(): void
    {
        [$address, $secret] = $this->wallet();
        [, $otherSecret] = $this->wallet();
        $this->user->forceFill(['solana_address' => $address])->save();
        $login = fn ($signature) => $this->postJson(route('wallet.login'), ['address' => $address, 'signature' => $signature]);

        // Ditandatangani kunci lain
        $login($this->sign('login', $address, $otherSecret))->assertStatus(422)->assertJsonValidationErrors('wallet');

        // Tanpa meminta pesan dulu / pesan dipakai ulang
        $signature = $this->sign('login', $address, $secret);
        $this->session(['wallet_challenge' => null]);
        $login($signature)->assertStatus(422);

        // Pesan untuk "tautkan" tidak bisa dipakai untuk masuk
        $this->actingAs($this->user);
        $linkSig = $this->sign('link', $address, $secret);
        $this->post(route('logout'));
        $login($linkSig)->assertStatus(422);

        // Kedaluwarsa setelah 5 menit
        $signature = $this->sign('login', $address, $secret);
        $this->travel(6)->minutes();
        $login($signature)->assertStatus(422);

        // Tanda tangan rusak
        $this->sign('login', $address, $secret);
        $login('bukan-base64!!')->assertStatus(422);

        $this->assertGuest();
    }

    public function test_replaying_a_used_signature_fails(): void
    {
        [$address, $secret] = $this->wallet();
        $this->user->forceFill(['solana_address' => $address])->save();

        $signature = $this->sign('login', $address, $secret);
        $this->postJson(route('wallet.login'), ['address' => $address, 'signature' => $signature])->assertOk();
        $this->post(route('logout'));
        $this->postJson(route('wallet.login'), ['address' => $address, 'signature' => $signature])->assertStatus(422);
        $this->assertGuest();
    }

    public function test_unlinked_wallet_cannot_log_in_and_wallet_is_one_account_only(): void
    {
        [$address, $secret] = $this->wallet();

        $this->postJson(route('wallet.login'), ['address' => $address, 'signature' => $this->sign('login', $address, $secret)])
            ->assertStatus(422)->assertJsonValidationErrors('wallet');
        $this->assertGuest();

        User::factory()->create(['solana_address' => $address]);
        $this->actingAs($this->user);
        $this->link($address, $secret)->assertStatus(422)->assertJsonValidationErrors('wallet');
        $this->assertNull($this->user->fresh()->solana_address);

        // Tamu tidak bisa meminta pesan "tautkan"
        $this->post(route('logout'));
        $this->postJson(route('wallet.challenge'), ['address' => $address, 'purpose' => 'link'])->assertUnauthorized();
    }

    public function test_unlink_wallet(): void
    {
        [$address] = $this->wallet();
        $this->user->forceFill(['solana_address' => $address])->save();

        $this->actingAs($this->user)->delete(route('wallet.unlink'))->assertRedirect(route('profile'));
        $this->assertNull($this->user->fresh()->solana_address);
    }
}
