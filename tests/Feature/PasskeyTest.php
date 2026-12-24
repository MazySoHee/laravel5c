<?php

namespace Tests\Feature;

use App\Models\Passkey;
use App\Models\User;
use App\Support\WebAuthn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Menirukan sensor sidik jari dengan kunci ES256 khusus tes */
class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    // Kunci uji P-256, hanya dipakai di tes ini
    private const TEST_KEY = "-----BEGIN PRIVATE KEY-----\nMIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgYxIu7s2rHp89cB2Z\nCDbGU6/mPNPhyenZokiXglzgHFKhRANCAAR6RF/Fc7gbGeDQ99r6Gw+GU7VJsjJC\nCvu02OTkp0aE0+E42eODs8PRxuLNaPzuOcD8XK/WNZkmV0PAPKtXFSRE\n-----END PRIVATE KEY-----\n";

    private const CRED_ID = 'credential-uji-123';

    private User $user;

    private string $origin;

    private string $host;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->origin = rtrim(config('app.url'), '/');
        $this->host = parse_url($this->origin, PHP_URL_HOST);
    }

    private function spki(): string
    {
        $pem = openssl_pkey_get_details(openssl_pkey_get_private(self::TEST_KEY))['key'];

        return base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $pem));
    }

    private function authData(int $flags, int $count, bool $attested = false, ?string $host = null): string
    {
        $data = hash('sha256', $host ?? $this->host, true).chr($flags).pack('N', $count);

        return $attested ? $data.str_repeat("\0", 16).pack('n', strlen(self::CRED_ID)).self::CRED_ID.'cose' : $data;
    }

    private function clientData(string $type, string $challenge, ?string $origin = null): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin ?? $this->origin]);
    }

    private function register(array $override = []): TestResponse
    {
        $challenge = $this->postJson(route('passkeys.options'), ['pin' => '123456'])->assertOk()->json('challenge');

        return $this->postJson(route('passkeys.store'), $override + [
            'id' => WebAuthn::b64u(self::CRED_ID),
            'clientDataJSON' => WebAuthn::b64u($this->clientData('webauthn.create', $challenge)),
            'authenticatorData' => WebAuthn::b64u($this->authData(0x45, 0, true)),
            'publicKey' => WebAuthn::b64u($this->spki()),
            'publicKeyAlgorithm' => -7,
        ]);
    }

    /** Ambil challenge buka kunci lalu tanda tangani seperti perangkat sungguhan */
    private function unlock(int $count = 0, int $flags = 0x05, ?string $key = null): TestResponse
    {
        $challenge = $this->postJson(route('lock.biometric.options'))->assertOk()->json('challenge');
        $client = $this->clientData('webauthn.get', $challenge);
        $auth = $this->authData($flags, $count);
        openssl_sign($auth.hash('sha256', $client, true), $sig, openssl_pkey_get_private($key ?? self::TEST_KEY), OPENSSL_ALGO_SHA256);

        return $this->postJson(route('lock.biometric'), [
            'id' => WebAuthn::b64u(self::CRED_ID),
            'clientDataJSON' => WebAuthn::b64u($client),
            'authenticatorData' => WebAuthn::b64u($auth),
            'signature' => WebAuthn::b64u($sig),
        ]);
    }

    public function test_register_requires_correct_pin(): void
    {
        $this->postJson(route('passkeys.options'), ['pin' => '000000'])->assertJsonValidationErrors(['pin' => 'PIN salah.']);
        $options = $this->postJson(route('passkeys.options'), ['pin' => '123456'])->assertOk();
        $this->assertSame('platform', $options->json('authenticatorSelection.authenticatorAttachment'));
        $this->assertSame('required', $options->json('authenticatorSelection.userVerification'));
    }

    public function test_register_then_unlock_lock_screen(): void
    {
        $this->register()->assertOk()->assertJson(['redirect' => route('profile')]);
        $this->assertSame(1, Passkey::count());
        $this->get(route('profile'))->assertSee('Aktif di 1 perangkat');

        $this->withSession(['pin_locked' => true, 'url.intended' => route('goals.index')]);
        $this->get(route('lock'))->assertSee('Buka dengan sidik jari / Face ID');
        $this->unlock()->assertOk()->assertJson(['redirect' => route('goals.index')]);
        $this->assertFalse(session()->has('pin_locked'));
        $this->get(route('dashboard'))->assertOk();
        $this->assertNotNull(Passkey::first()->last_used_at);
    }

    public function test_register_rejects_wrong_origin_reused_challenge_and_missing_verification(): void
    {
        $challenge = $this->postJson(route('passkeys.options'), ['pin' => '123456'])->json('challenge');
        $body = [
            'id' => WebAuthn::b64u(self::CRED_ID),
            'clientDataJSON' => WebAuthn::b64u($this->clientData('webauthn.create', $challenge, 'https://situs-palsu.test')),
            'authenticatorData' => WebAuthn::b64u($this->authData(0x45, 0, true)),
            'publicKey' => WebAuthn::b64u($this->spki()),
            'publicKeyAlgorithm' => -7,
        ];
        $this->postJson(route('passkeys.store'), $body)->assertJsonValidationErrors('biometric');

        // Challenge sudah terpakai di atas, jadi tidak bisa diulang walau origin benar
        $body['clientDataJSON'] = WebAuthn::b64u($this->clientData('webauthn.create', $challenge));
        $this->postJson(route('passkeys.store'), $body)->assertJsonValidationErrors(['biometric' => 'Waktu verifikasi habis. Coba lagi.']);

        // Tanpa flag UV (sidik jari tidak diperiksa)
        $this->register(['authenticatorData' => WebAuthn::b64u($this->authData(0x41, 0, true))])->assertJsonValidationErrors('biometric');
        $this->assertSame(0, Passkey::count());
    }

    public function test_unlock_rejects_forged_signature_other_site_and_cloned_counter(): void
    {
        $this->register();
        $this->withSession(['pin_locked' => true]);

        $otherKey = "-----BEGIN PRIVATE KEY-----\nMIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgLplQC31QZ4G4LucW\nId623bNhYbaSmeLC5Pw/8eNCR4+hRANCAARGbdVGw1tzCajUImpMFv4TZVUNjsNh\n+ympUYi2E7yexJV33B3CvEuKtmf3NOe6Q350IovkUnt2WOS7qBADmRV6\n-----END PRIVATE KEY-----\n";
        $this->unlock(0, 0x05, $otherKey)->assertJsonValidationErrors(['biometric' => 'Tanda tangan perangkat tidak valid.']);
        $this->unlock(0, 0x01)->assertJsonValidationErrors('biometric'); // tanpa UV

        $this->unlock(5)->assertOk();
        $this->withSession(['pin_locked' => true]);
        $this->unlock(5)->assertJsonValidationErrors(['biometric' => 'Kunci perangkat terdeteksi disalin. Hapus lalu daftarkan ulang.']);
        $this->assertSame(5, Passkey::first()->sign_count);
    }

    public function test_other_user_cannot_use_or_delete_passkey(): void
    {
        $this->register();
        $passkey = Passkey::first();

        $other = User::factory()->create(['phone' => '089999999996']);
        $this->actingAs($other);
        $this->delete(route('passkeys.destroy', $passkey))->assertNotFound();
        $this->get(route('profile'))->assertSee('Belum aktif');

        $this->withSession(['pin_locked' => true]);
        $this->postJson(route('lock.biometric.options'))->assertJsonValidationErrors('biometric');
        $this->get(route('lock'))->assertDontSee('Buka dengan sidik jari');
        $this->assertSame(1, Passkey::withoutGlobalScopes()->count());

        $this->actingAs($this->user)->withSession(['pin_locked' => false]);
        $this->delete(route('passkeys.destroy', $passkey))->assertRedirect(route('profile'));
        $this->assertSame(0, Passkey::count());
    }
}
