<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserTransfer;
use App\Models\WalletAddress;
use App\Models\WalletMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CryptoHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const ADDR = 'TokenkegQfeZyiNwAJbNbGKPFXCWuBvf9Ss623VQ5DA';
    private const OTHER = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';
    private const USDC = 'EPjFWdd5AufqSSqeM2qN1xzybapC8G4wEGGkZwyTDt1v';

    private User $me;
    /** @var array<string, array> signature => transaksi di "blockchain" */
    private array $chain = [];
    private array $v1 = [];
    private int $batchCalls = 0;
    private ?int $failBatchCall = null;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->me = User::factory()->create();
        $this->actingAs($this->me);

        Http::fake(function (Request $req) {
            $body = $req->data();
            if (array_is_list($body)) { // batch getTransaction
                if (++$this->batchCalls === $this->failBatchCall) {
                    return Http::response(['jsonrpc' => '2.0', 'error' => ['code' => 429, 'message' => 'Too many requests']], 429);
                }

                return Http::response(array_map(function ($call) {
                    [$sig, $opt] = $call['params'];
                    if (in_array($sig, $this->v1, true) && $opt['maxSupportedTransactionVersion'] < 1) {
                        return ['jsonrpc' => '2.0', 'id' => $call['id'], 'error' => ['code' => -32015, 'message' => 'Transaction version (1) is not supported by the requesting client. Please try the request again with the following configuration parameter: "maxSupportedTransactionVersion": 1']];
                    }

                    return ['jsonrpc' => '2.0', 'id' => $call['id'], 'result' => $this->chain[$sig] ?? null];
                }, $body));
            }

            // getSignaturesForAddress: terbaru dulu, berhenti di `until`
            $sigs = [];
            foreach (array_reverse(array_keys($this->chain)) as $sig) {
                if ($sig === ($body['params'][1]['until'] ?? null)) {
                    break;
                }
                $sigs[] = ['signature' => $sig];
            }

            return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => array_slice($sigs, 0, $body['params'][1]['limit'])]);
        });
    }

    /** Transaksi jsonParsed: selisih lamport untuk ADDR, plus saldo token opsional [mint, owner, pre, post] */
    private function tx(int $lamportDelta, array $tokens = [], $err = null): array
    {
        $pre = $post = [];
        foreach ($tokens as $i => [$mint, $owner, $a, $b]) {
            $pre[] = ['accountIndex' => $i + 2, 'mint' => $mint, 'owner' => $owner, 'uiTokenAmount' => ['uiAmountString' => $a]];
            $post[] = ['accountIndex' => $i + 2, 'mint' => $mint, 'owner' => $owner, 'uiTokenAmount' => ['uiAmountString' => $b]];
        }

        return [
            'blockTime'   => now()->timestamp,
            'transaction' => ['message' => ['accountKeys' => [['pubkey' => self::OTHER], ['pubkey' => self::ADDR]]]],
            'meta'        => [
                'err' => $err, 'preBalances' => [5_000_000_000, 2_000_000_000], 'postBalances' => [5_000_000_000, 2_000_000_000 + $lamportDelta],
                'preTokenBalances' => $pre, 'postTokenBalances' => $post,
            ],
        ];
    }

    public function test_balance_changes_are_read_per_coin(): void
    {
        $tx = $this->tx(-500_005_000, [
            [self::USDC, self::ADDR, '1.5', '12'],                                     // USDC milik wallet ini: +10,5
            [self::USDC, self::OTHER, '50', '0'],                                      // milik orang lain: diabaikan
            ['So1anaMemeCoin1111111111111111111111111111', self::ADDR, '0', '999'],    // token tak dikenal: diabaikan
        ]);
        $this->assertSame(['solana' => '-0.500005000', 'usd-coin' => '10.500000000'], WalletAddress::movementsIn($tx, self::ADDR));

        // Akun token baru (tidak ada saldo sebelumnya) dan alamat yang tidak terlibat
        $tx['meta']['preTokenBalances'] = [];
        $this->assertSame('12.000000000', WalletAddress::movementsIn($tx, self::ADDR)['usd-coin']);
        $this->assertSame([], WalletAddress::movementsIn($tx, '11111111111111111111111111111111'));
    }

    public function test_sync_stores_new_movements_only_once(): void
    {
        $wallet = WalletAddress::create(['user_id' => $this->me->id, 'network' => 'solana', 'address' => self::ADDR]);
        $this->chain = ['sigA' => $this->tx(1_000_000_000), 'sigB' => $this->tx(-5000, [[self::USDC, self::ADDR, '0', '7.25']]), 'sigC' => $this->tx(-5000, [], ['InstructionError' => [0, 'Custom']])];
        $this->v1 = ['sigB'];

        $this->assertTrue($wallet->syncMovements());
        $this->assertSame('sigC', $wallet->fresh()->last_signature);
        $moves = WalletMovement::orderBy('id')->get(['signature', 'coin', 'amount', 'failed'])->map(fn ($m) => [$m->signature, $m->coin, (float) $m->amount, $m->failed])->all();
        $this->assertEquals([
            ['sigA', 'solana', 1.0, false],
            ['sigB', 'solana', -0.000005, false],
            ['sigB', 'usd-coin', 7.25, false],   // transaksi versi 1 tetap terbaca
            ['sigC', 'solana', -0.000005, true], // gagal: hanya biaya
        ], $moves);

        // Dalam 5 menit tidak membaca ulang; sesudahnya hanya transaksi baru
        Http::assertSentCount(3);
        $this->assertTrue($wallet->syncMovements());
        Http::assertSentCount(3);

        Cache::flush();
        $this->chain['sigD'] = $this->tx(250_000_000);
        $this->assertTrue($wallet->fresh()->syncMovements());
        $this->assertSame(5, WalletMovement::count());
        Http::assertSent(fn (Request $r) => ! array_is_list($r->data()) && ($r->data()['params'][1]['until'] ?? null) === 'sigC');
    }

    public function test_rate_limited_sync_keeps_progress_and_resumes(): void
    {
        $wallet = WalletAddress::create(['user_id' => $this->me->id, 'network' => 'solana', 'address' => self::ADDR]);
        foreach (range(1, 7) as $i) {
            $this->chain["sig{$i}"] = $this->tx($i * 1000);
        }
        $this->failBatchCall = 2; // kelompok kedua (sig6, sig7) kena batas

        $this->assertFalse($wallet->syncMovements());
        $this->assertSame('sig5', $wallet->fresh()->last_signature);
        $this->assertSame(5, WalletMovement::count());

        Cache::flush();
        $this->assertTrue($wallet->fresh()->syncMovements());
        $this->assertSame(7, WalletMovement::count());
    }

    public function test_page_combines_transfers_and_wallet_movements(): void
    {
        $friend = User::factory()->create(['name' => 'Rani Putri']);
        $stranger = User::factory()->create();
        $wallet = WalletAddress::create(['user_id' => $this->me->id, 'network' => 'solana', 'address' => self::ADDR]);
        $theirs = WalletAddress::create(['user_id' => $stranger->id, 'network' => 'solana', 'address' => self::OTHER]);

        UserTransfer::create(['sender_id' => $this->me->id, 'recipient_id' => $friend->id, 'coin' => 'solana', 'amount' => '0.5']);
        UserTransfer::create(['sender_id' => $friend->id, 'recipient_id' => $this->me->id, 'coin' => 'usd-coin', 'amount' => '3']);
        UserTransfer::create(['sender_id' => $this->me->id, 'recipient_id' => $friend->id, 'amount' => '50000']); // Rupiah: bukan crypto
        UserTransfer::create(['sender_id' => $this->me->id, 'coin' => 'solana', 'amount' => '1', 'network' => 'devnet', 'to_address' => self::OTHER, 'tx_signature' => 'sigDev']);
        UserTransfer::create(['sender_id' => $this->me->id, 'coin' => 'solana', 'amount' => '0.2', 'network' => 'mainnet', 'to_address' => self::OTHER, 'tx_signature' => 'sigMain']);

        $move = fn ($w, $sig, $amount) => WalletMovement::create(['user_id' => $w->user_id, 'wallet_address_id' => $w->id, 'signature' => $sig, 'coin' => 'solana', 'amount' => $amount, 'occurred_at' => now()]);
        $move($wallet, 'sigIn', '2');
        $move($wallet, 'sigMain', '-0.200005'); // kiriman Sakuria di atas: tidak dihitung dua kali
        $move($theirs, 'sigX', '99');           // wallet orang lain: tidak tampil

        $res = $this->get(route('transactions.crypto'))->assertOk()
            ->assertSee('Kirim ke Rani P.')->assertSee('Terima dari Rani P.')->assertSee('Kirim ke EPjF…Dt1v')
            ->assertSee('On-chain (devnet)')->assertSee('Masuk ke wallet Toke…Q5DA')->assertDontSee('99 SOL');

        $this->assertCount(5, $res->viewData('entries'));
        $this->assertEquals([
            'solana'   => ['out' => '0.7000000000', 'in' => '2.0000000000'], // SOL devnet tidak dihitung
            'usd-coin' => ['in' => '3.0000000000'],
        ], $res->viewData('summary'));

        $this->get(route('transactions.crypto', ['month' => '2020-01']))->assertOk()->assertSee('Belum ada pergerakan crypto bulan ini');
        $this->get(route('transactions.crypto', ['month' => 'xx']))->assertSessionHasErrors('month');
    }
}
