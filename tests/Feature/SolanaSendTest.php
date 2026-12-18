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
    /** Akun on-chain untuk getMultipleAccounts (jsonParsed); yang tidak ada = null */
    private array $accounts = [];

    private const USDC = '4zMMC9srt5Ri5X14GAgXhaHii3GnPAEERYPJgZJDncDU'; // mint USDC devnet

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
                'getMinimumBalanceForRentExemption' => $req['params'][0] === 165 ? 2_039_280 : 890_880,
                'getMultipleAccounts' => ['value' => array_map(fn ($k) => $this->accounts[$k] ?? null, $req['params'][0])],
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

    private function tokenAccount(string $amount): array
    {
        return ['owner' => Solana::TOKEN_PROGRAM, 'data' => ['parsed' => ['info' => ['tokenAmount' => ['amount' => $amount, 'uiAmountString' => (string) ((int) $amount / 1_000_000)]]]]];
    }

    private function chainTokenTx(string $from, string $to, string $amount): array
    {
        return [
            'meta' => ['err' => null],
            'transaction' => ['message' => [
                'accountKeys' => [['pubkey' => $from, 'signer' => true]],
                'instructions' => [
                    ['program' => 'spl-associated-token-account', 'parsed' => ['type' => 'createIdempotent', 'info' => []]],
                    ['program' => 'spl-token', 'parsed' => ['type' => 'transferChecked', 'info' => [
                        'source' => Solana::associatedTokenAddress($from, self::USDC), 'destination' => Solana::associatedTokenAddress($to, self::USDC),
                        'mint' => self::USDC, 'authority' => $from, 'tokenAmount' => ['amount' => $amount, 'decimals' => 6],
                    ]]],
                ],
            ]],
        ];
    }

    public function test_associated_token_address_matches_chain(): void
    {
        // Pasangan nyata dari devnet (akun token USDC milik wallet ini)
        $this->assertSame('DeJGcDqExnXDaMc2TX4bG9A5hRQ5SPxszsb37Zq4kNj3', Solana::associatedTokenAddress('75AjMdh7Gn1TLigfze541AVJGJ4TyqBEaRZk3pozfBza', self::USDC));
        $this->assertTrue(Solana::isOnCurve(Solana::publicKey('75AjMdh7Gn1TLigfze541AVJGJ4TyqBEaRZk3pozfBza')));
        $this->assertFalse(Solana::isOnCurve(Solana::publicKey('DeJGcDqExnXDaMc2TX4bG9A5hRQ5SPxszsb37Zq4kNj3')));
    }

    public function test_send_usdc_to_sakuria_user_creates_recipient_token_account_and_is_recorded(): void
    {
        $this->accounts[Solana::associatedTokenAddress(self::A, self::USDC)] = $this->tokenAccount('5000000'); // 5 USDC
        $res = $this->prepare(['coin' => 'usd-coin', 'amount' => '1.5', 'note' => 'kopi'])->assertOk();
        $this->assertSame(Solana::tokenTransferTransaction(self::A, self::B, self::USDC, '1500000', 6, self::HASH), base64_decode($res->json('transaction')));

        $this->chainTx = $this->chainTokenTx(self::A, self::B, '1400000'); // jumlah lain: ditolak
        $this->confirm(random_bytes(64))->assertStatus(422);

        $this->prepare(['coin' => 'usd-coin', 'amount' => '1.5', 'note' => 'kopi'])->assertOk();
        $this->chainTx = $this->chainTokenTx(self::A, self::B, '1500000');
        $this->confirm(random_bytes(64))->assertOk();

        $t = UserTransfer::sole();
        $this->assertSame(['usd-coin', $this->recipient->id, self::B], [$t->coin, $t->recipient_id, $t->to_address]);
        $this->assertEquals(1.5, (float) $t->amount);
        $this->get(route('user-transfers.index'))->assertSee('-1,5 USDC');
    }

    public function test_usdc_prepare_rejections(): void
    {
        $ata = Solana::associatedTokenAddress(self::A, self::USDC);
        $this->prepare(['coin' => 'usd-coin', 'amount' => '1'])->assertStatus(422)->assertJsonValidationErrors('amount')->assertSee('0 USDC'); // belum punya USDC
        $this->accounts[$ata] = $this->tokenAccount('5000000');

        $this->prepare(['coin' => 'usd-coin', 'amount' => '0.0000001'])->assertStatus(422)->assertSee('Maksimal 6 angka');
        $this->prepare(['coin' => 'tether', 'amount' => '1'])->assertStatus(422)->assertJsonValidationErrors('coin');       // USDT tidak ada di devnet
        $this->prepare(['coin' => 'usd-coin', 'mode' => 'address', 'address' => $ata, 'amount' => '1'])                      // alamat akun token
            ->assertStatus(422)->assertJsonValidationErrors('address');

        // SOL tidak cukup untuk biaya + sewa akun token penerima
        $this->balances[self::A] = 1_000_000;
        $this->prepare(['coin' => 'usd-coin', 'amount' => '1'])->assertStatus(422)->assertSee('0,002044');
        // ...tapi cukup bila penerima sudah punya akun USDC
        $this->accounts[Solana::associatedTokenAddress(self::B, self::USDC)] = $this->tokenAccount('0');
        $this->prepare(['coin' => 'usd-coin', 'amount' => '1'])->assertOk();
    }

    public function test_page_shows_usdc_balance(): void
    {
        $this->accounts[Solana::associatedTokenAddress(self::A, self::USDC)] = $this->tokenAccount('2500000');
        $this->get(route('solana-send.create'))->assertOk()->assertSee('2 SOL')->assertSee('2,5 USDC')->assertSee('coin_usd-coin', false);
    }

    public function test_note_is_written_on_chain_only_when_asked(): void
    {
        $tx = fn (array $f) => base64_decode($this->prepare($f)->assertOk()->json('transaction'));

        $this->assertSame(Solana::transferTransaction(self::A, self::B, '500000000', self::HASH), $tx(['note' => 'rahasia']));
        $this->assertSame(Solana::transferTransaction(self::A, self::B, '500000000', self::HASH, 'patungan'), $tx(['note' => 'patungan', 'onchain' => true]));
        $this->assertStringContainsString('patungan', $tx(['note' => 'patungan', 'onchain' => true]));
        // Emoji hanya boleh di catatan Sakuria, tidak di blockchain (terlalu mahal compute unit)
        $this->prepare(['note' => 'patungan 🍜', 'onchain' => true])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->assertNotNull($tx(['note' => 'patungan 🍜']));
        $this->assertSame(Solana::transferTransaction(self::A, self::B, '500000000', self::HASH), $tx(['note' => '', 'onchain' => true])); // tanpa teks: tanpa memo

        $this->accounts[Solana::associatedTokenAddress(self::A, self::USDC)] = $this->tokenAccount('5000000');
        $this->assertSame(Solana::tokenTransferTransaction(self::A, self::B, self::USDC, '1000000', 6, self::HASH, 'kopi'),
            $tx(['coin' => 'usd-coin', 'amount' => '1', 'note' => 'kopi', 'onchain' => true]));
    }
}
