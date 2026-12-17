<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserTransfer;
use App\Support\Solana;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SolanaSendTest extends TestCase
{
    use RefreshDatabase;

    // Kunci publik Solana yang sah
    private const A = 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA'; // pengirim
    private const B = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v'; // penerima (pengguna Sakuria)
    private const C = 'Es9vMFrzaCERmJfrF4H2FYD4KCoNpDvsPBvVnuoZp8Rr'; // alamat luar
    private const HASH = 'GHtXQBsoZHVnNFa9YevAzFr17DJjgHXk3ycTKD5xD3Zi';

    private User $sender;
    private User $recipient;
    /** Jawaban RPC tiruan, bisa diubah per tes */
    private array $balances = [self::A => 2_000_000_000, self::B => 1_000_000, self::C => 0];
    private ?array $chainTx = null;
    private int $blockHeight = 900;
    /** Tiru transaksi versi 1: RPC menolak permintaan dengan maxSupportedTransactionVersion 0 */
    private bool $txIsV1 = false;
    private bool $rpcDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sender = User::factory()->create(['name' => 'Alice Wonder', 'solana_address' => self::A]);
        $this->recipient = User::factory()->create(['name' => 'Bob Santoso', 'solana_address' => self::B, 'solana_receive' => true]);
        $this->actingAs($this->sender);

        Http::fake(function (Request $req) {
            if ($this->rpcDown) {
                return Http::response('down', 503);
            }
            if ($req['method'] === 'getTransaction' && $this->txIsV1 && ($req['params'][1]['maxSupportedTransactionVersion'] ?? 0) < 1) {
                return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'error' => ['code' => -32015,
                    'message' => 'Transaction version (1) is not supported by the requesting client. Please try the request again with the following configuration parameter: "maxSupportedTransactionVersion": 1']]);
            }

            $result = match ($req['method']) {
                'getBalance' => ['value' => $this->balances[$req['params'][0]] ?? 0],
                'getMinimumBalanceForRentExemption' => 890_880,
                'getLatestBlockhash' => ['value' => ['blockhash' => self::HASH, 'lastValidBlockHeight' => 1000]],
                'getTransaction' => $this->chainTx,
                'getBlockHeight' => $this->blockHeight,
            };

            return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => $result]);
        });
    }

    /** Transaksi seperti yang dikembalikan getTransaction (jsonParsed) */
    private function chainTx(string $from, string $to, int $lamports, $err = null): array
    {
        return [
            'meta' => ['err' => $err],
            'transaction' => ['message' => [
                'accountKeys' => [['pubkey' => $from, 'signer' => true], ['pubkey' => $to, 'signer' => false]],
                'instructions' => [
                    ['program' => 'compute-budget', 'parsed' => null], // wallet boleh menambah instruksi biaya
                    ['program' => 'system', 'parsed' => ['type' => 'transfer', 'info' => ['source' => $from, 'destination' => $to, 'lamports' => $lamports]]],
                ],
            ]],
        ];
    }

    private function prepare(array $fields)
    {
        return $this->postJson(route('solana-send.prepare'), $fields + ['mode' => 'user', 'phone' => $this->recipient->phone, 'amount' => '0.5']);
    }

    private function confirm(string $sig)
    {
        return $this->postJson(route('solana-send.confirm'), ['signature' => base64_encode($sig)]);
    }

    public function test_send_to_sakuria_user_is_built_correctly_and_recorded_after_chain_verification(): void
    {
        $res = $this->prepare(['note' => 'patungan'])->assertOk()->assertJson(['chain' => 'solana:devnet', 'from' => self::A]);

        // Server memberi transaksi transfer 0,5 SOL A -> B yang belum ditandatangani
        $this->assertSame(Solana::transferTransaction(self::A, self::B, '500000000', self::HASH), base64_decode($res->json('transaction')));

        $sig = random_bytes(64);
        $this->confirm($sig)->assertStatus(202); // belum terlihat di jaringan
        $this->assertSame(0, UserTransfer::count());

        $this->chainTx = $this->chainTx(self::A, self::B, 500_000_000);
        $this->confirm($sig)->assertOk()->assertJson(['redirect' => route('user-transfers.index')]);

        $t = UserTransfer::sole();
        $this->assertSame([$this->sender->id, $this->recipient->id, 'solana', 'devnet', self::B, Solana::base58Encode($sig), 'patungan'],
            [$t->sender_id, $t->recipient_id, $t->coin, $t->network, $t->to_address, $t->tx_signature, $t->note]);
        $this->assertEquals(0.5, (float) $t->amount);

        $this->get(route('user-transfers.index'))->assertOk()->assertSee('Ke EPjF…Dt1v (Bob S.)')->assertSee('-0,5 SOL')
            ->assertSee('https://explorer.solana.com/tx/' . $t->tx_signature . '?cluster=devnet');
        $this->actingAs($this->recipient)->get(route('user-transfers.index'))->assertSee('Dari Alice W.')->assertSee('+0,5 SOL');

        // Sesi sudah dipakai: konfirmasi ulang ditolak dan tidak tercatat dua kali
        $this->actingAs($this->sender);
        $this->confirm($sig)->assertStatus(422);
        $this->assertSame(1, UserTransfer::count());
    }

    public function test_transaction_rebuilt_by_wallet_as_newer_version_is_still_verified(): void
    {
        $this->prepare([])->assertOk();
        $this->txIsV1 = true;
        $this->chainTx = $this->chainTx(self::A, self::B, 500_000_000);

        $this->confirm(random_bytes(64))->assertOk();
        $this->assertSame(1, UserTransfer::count());
    }

    public function test_send_to_any_address(): void
    {
        $this->balances[self::C] = 5_000_000;
        $res = $this->prepare(['mode' => 'address', 'address' => self::C, 'amount' => '0.000000001'])->assertOk();
        $this->assertSame(Solana::transferTransaction(self::A, self::C, '1', self::HASH), base64_decode($res->json('transaction')));

        $this->chainTx = $this->chainTx(self::A, self::C, 1);
        $this->confirm(random_bytes(64))->assertOk();
        $this->assertNull(UserTransfer::sole()->recipient_id);
    }

    public function test_prepare_rejections(): void
    {
        // Penerima belum mengizinkan
        $this->recipient->forceFill(['solana_receive' => false])->save();
        $this->prepare([])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->recipient->forceFill(['solana_receive' => true])->save();

        $this->prepare(['phone' => $this->sender->phone])->assertStatus(422)->assertJsonValidationErrors('phone');           // diri sendiri
        $this->prepare(['mode' => 'address', 'address' => self::A])->assertStatus(422)->assertJsonValidationErrors('address'); // wallet sendiri
        $this->prepare(['mode' => 'address', 'address' => '0x742d35Cc6634C0532925a3b844Bc454e4438f44e'])->assertStatus(422)->assertJsonValidationErrors('address');
        $this->prepare(['amount' => '2'])->assertStatus(422)->assertJsonValidationErrors('amount');                          // saldo 2 SOL - biaya
        $this->prepare(['amount' => '0.0000000001'])->assertStatus(422)->assertJsonValidationErrors('amount');               // > 9 desimal
        $this->prepare(['mode' => 'address', 'address' => self::C, 'amount' => '0.0001'])                                    // alamat kosong < rent
            ->assertStatus(422)->assertJsonValidationErrors('amount')->assertSee('0,00089088');

        $this->sender->forceFill(['solana_address' => null])->save();
        $this->prepare([])->assertStatus(422)->assertJsonValidationErrors('wallet');
        $this->assertNull(session('sol_send'));
    }

    public function test_failed_mismatched_and_expired_transactions_are_not_recorded(): void
    {
        $this->prepare([])->assertOk();
        $this->chainTx = $this->chainTx(self::A, self::B, 500_000_000, ['InstructionError' => [0, 'Custom']]);
        $this->confirm(random_bytes(64))->assertStatus(422)->assertJsonValidationErrors('wallet');

        $this->prepare([])->assertOk();
        $this->chainTx = $this->chainTx(self::A, self::B, 400_000_000); // jumlah lain
        $this->confirm(random_bytes(64))->assertStatus(422);

        $this->prepare([])->assertOk();
        $this->chainTx = $this->chainTx(self::A, self::C, 500_000_000); // tujuan lain
        $this->confirm(random_bytes(64))->assertStatus(422);

        $this->prepare([])->assertOk();
        $this->chainTx = null;
        $this->blockHeight = 1001; // melewati lastValidBlockHeight
        $this->confirm(random_bytes(64))->assertStatus(422)->assertSee('kedaluwarsa');

        $this->confirm(random_bytes(64))->assertStatus(422); // tanpa persiapan
        $this->assertSame(0, UserTransfer::count());
    }

    public function test_page_shows_devnet_balance_refreshed_after_send(): void
    {
        $this->get(route('solana-send.create'))->assertOk()->assertSee('Saldo di devnet (uji coba, tanpa nilai)')->assertSee('2 SOL');

        // Masih dalam cache 30 detik: saldo baru di jaringan belum terbaca...
        $this->balances[self::A] = 1_499_995_000;
        $this->get(route('solana-send.create'))->assertSee('2 SOL');

        // ...tapi kiriman yang berhasil langsung menghapus cache
        $this->prepare([])->assertOk();
        $this->chainTx = $this->chainTx(self::A, self::B, 500_000_000);
        $this->confirm(random_bytes(64))->assertOk();
        $this->get(route('solana-send.create'))->assertSee('1,499995 SOL');
    }

    public function test_page_still_opens_when_balance_cannot_be_read(): void
    {
        $this->rpcDown = true;
        $this->get(route('solana-send.create'))->assertOk()->assertSee('Belum terbaca');
    }

    public function test_receive_toggle_and_unlink_resets_it(): void
    {
        $this->actingAs($this->recipient);
        $this->put(route('wallet.receive'))->assertRedirect(route('profile'));
        $this->assertFalse($this->recipient->fresh()->solana_receive);
        $this->put(route('wallet.receive'));
        $this->assertTrue($this->recipient->fresh()->solana_receive);

        $this->delete(route('wallet.unlink'));
        $this->assertFalse($this->recipient->fresh()->solana_receive);
    }

    public function test_page_requires_linked_wallet_and_shows_devnet_notice(): void
    {
        $this->get(route('solana-send.create'))->assertOk()->assertSee('Mode uji coba (devnet)')->assertSee('Toke…Q5DA');
        $this->sender->forceFill(['solana_address' => null])->save();
        $this->get(route('solana-send.create'))->assertOk()->assertSee('Tautkan wallet dulu');
    }
}
