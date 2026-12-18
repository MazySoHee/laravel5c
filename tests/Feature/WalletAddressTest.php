<?php

namespace Tests\Feature;

use App\Models\CryptoHolding;
use App\Models\User;
use App\Models\WalletAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WalletAddressTest extends TestCase
{
    use RefreshDatabase;

    // Kunci publik Solana yang sah (program Token & mint USDC)
    private const ADDR = 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA';
    private const ADDR2 = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';

    private bool $rpcDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->actingAs(User::factory()->create());

        Http::fake(function (Request $req) {
            if (str_contains($req->url(), 'coingecko')) {
                return Http::response(['solana' => ['idr' => 2_000_000], 'usd-coin' => ['idr' => 16_000], 'tether' => ['idr' => 16_000]]);
            }
            if ($this->rpcDown) {
                return Http::response('down', 503);
            }

            return match ($req['method']) {
                // 1,5 SOL
                'getBalance' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['value' => 1_500_000_000]]),
                // 25,5 USDC + token tak dikenal (diabaikan)
                'getTokenAccountsByOwner' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['value' => [
                    ['account' => ['data' => ['parsed' => ['info' => ['mint' => 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v', 'tokenAmount' => ['uiAmountString' => '25.5']]]]]],
                    ['account' => ['data' => ['parsed' => ['info' => ['mint' => 'So1anaMemeCoin1111111111111111111111111111', 'tokenAmount' => ['uiAmountString' => '999']]]]]],
                ]]]),
            };
        });
    }

    public function test_solana_address_validation(): void
    {
        $this->assertTrue(WalletAddress::isValidSolanaAddress(self::ADDR));
        $this->assertTrue(WalletAddress::isValidSolanaAddress('11111111111111111111111111111111')); // 32 byte nol
        $this->assertFalse(WalletAddress::isValidSolanaAddress(str_repeat('z', 44))); // 33 byte
        $this->assertFalse(WalletAddress::isValidSolanaAddress('0x742d35Cc6634C0532925a3b844Bc454e4438f44e')); // alamat Ethereum
        $this->assertFalse(WalletAddress::isValidSolanaAddress('abc'));

        $this->post(route('wallets.store'), ['address' => '0x742d35Cc6634C0532925a3b844Bc454e4438f44e'])->assertSessionHasErrors('address');
        $this->post(route('wallets.store'), ['address' => self::ADDR])->assertRedirect(route('crypto.index'));
        $this->post(route('wallets.store'), ['address' => self::ADDR])->assertSessionHasErrors('address'); // duplikat
        $this->assertSame(1, WalletAddress::count());
    }

    public function test_wallet_balance_is_read_from_chain_and_counted_in_totals(): void
    {
        $this->post(route('wallets.store'), ['address' => self::ADDR, 'label' => 'Phantom utama']);
        CryptoHolding::create(['coin' => 'solana', 'quantity' => '1']); // catatan manual tetap dihitung

        // 1,5 SOL x 2 jt + 25,5 USDC x 16 rb = 3.408.000; + 1 SOL manual = 5.408.000
        $this->get(route('crypto.index'))->assertOk()
            ->assertSee('Phantom utama')->assertSee('1,5 SOL · 25,5 USDC')->assertSee('Rp 3.408.000')->assertSee('Rp 5.408.000')
            ->assertDontSee('999');
        $this->get(route('accounts.index'))->assertSee('2 aset')->assertSee('Rp 5.408.000');
        $this->get(route('dashboard'))->assertSee('Rp 5.408.000');

        // Saldo di-cache: 3 halaman di atas hanya membaca blockchain sekali (2 panggilan RPC)
        Http::assertSentCount(4); // 2 RPC + 1 harga CoinGecko + 1 daftar pasar
    }

    public function test_last_known_balance_is_used_when_rpc_fails(): void
    {
        $this->post(route('wallets.store'), ['address' => self::ADDR]);
        $this->get(route('crypto.index'))->assertSee('Rp 3.408.000');

        $this->rpcDown = true;
        Cache::forget('wallet:solana:' . self::ADDR); // cache 5 menit habis
        $this->get(route('crypto.index'))->assertOk()->assertSee('Rp 3.408.000');

        // Wallet baru yang belum pernah terbaca: tampil jelas, halaman tetap jalan
        $this->post(route('wallets.store'), ['address' => self::ADDR2]);
        $this->get(route('crypto.index'))->assertOk()->assertSee('Saldo belum bisa dibaca dari jaringan Solana');
    }

    public function test_cannot_delete_other_users_wallet(): void
    {
        $this->post(route('wallets.store'), ['address' => self::ADDR]);
        $wallet = WalletAddress::first();

        $this->actingAs(User::factory()->create())->delete(route('wallets.destroy', $wallet))->assertNotFound();
        $this->assertSame(1, WalletAddress::withoutGlobalScope('owner')->count());

        $this->actingAs(User::find($wallet->user_id))->delete(route('wallets.destroy', $wallet))->assertRedirect(route('crypto.index'));
        $this->assertSame(0, WalletAddress::count());
    }
}
