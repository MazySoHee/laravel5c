<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CryptoHolding;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UserTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $alice;
    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake(['api.coingecko.com/*' => Http::response(['bitcoin' => ['idr' => 1_000_000_000]])]);
        $this->alice = User::factory()->create(['name' => 'Alice Wonder Land']);
        $this->bob = User::factory()->create(['name' => 'Bob Santoso']);
        $this->actingAs($this->alice);
    }

    private function account(User $u, $balance): Account
    {
        return Account::withoutGlobalScope('owner')->create(['user_id' => $u->id, 'name' => 'Bank ' . $u->id, 'type' => 'bank', 'balance' => $balance, 'color' => 'ocean']);
    }

    public function test_rupiah_moves_to_recipients_first_account_and_is_recorded_on_both_sides(): void
    {
        $mine = $this->account($this->alice, 100000);
        $theirs = $this->account($this->bob, 5000);
        $this->account($this->bob, 0); // akun kedua penerima tidak tersentuh

        $this->post(route('user-transfers.store'), ['kind' => 'rupiah', 'phone' => $this->bob->phone, 'from_account_id' => $mine->id, 'amount' => '25000', 'note' => 'patungan', 'pin' => '123456'])
            ->assertRedirect(route('user-transfers.index'))->assertSessionHas('success', 'Terkirim ke Bob S..');

        $this->assertEquals(75000, $mine->fresh()->balance);
        $this->assertEquals(30000, $theirs->fresh()->balance);
        $this->assertDatabaseHas('transactions', ['user_id' => $this->alice->id, 'type' => 'expense', 'amount' => 25000, 'description' => 'Kirim ke Bob S. · patungan']);
        $this->assertDatabaseHas('transactions', ['user_id' => $this->bob->id, 'account_id' => $theirs->id, 'type' => 'income', 'description' => 'Dari Alice W. L. · patungan']);
        // Kategori penerima milik penerima sendiri
        $bobTx = Transaction::withoutGlobalScope('owner')->where('user_id', $this->bob->id)->first();
        $this->assertDatabaseHas('categories', ['id' => $bobTx->category_id, 'user_id' => $this->bob->id, 'name' => 'Transfer Pengguna']);

        $this->get(route('user-transfers.index'))->assertOk()->assertSee('Ke Bob S.')->assertSee('-Rp 25.000');
        $this->actingAs($this->bob)->get(route('user-transfers.index'))->assertOk()->assertSee('Dari Alice W. L.')->assertSee('+Rp 25.000');
    }

    public function test_rejects_wrong_pin_low_balance_self_unknown_phone_and_foreign_account(): void
    {
        $mine = $this->account($this->alice, 1000);
        $this->account($this->bob, 0);
        $base = ['kind' => 'rupiah', 'phone' => $this->bob->phone, 'from_account_id' => $mine->id, 'amount' => '500', 'pin' => '123456'];

        $this->post(route('user-transfers.store'), [...$base, 'pin' => '000000'])->assertSessionHasErrors('pin');
        $this->post(route('user-transfers.store'), [...$base, 'amount' => '5000'])->assertSessionHasErrors('amount');
        $this->post(route('user-transfers.store'), [...$base, 'phone' => $this->alice->phone])->assertSessionHasErrors('phone');
        $this->post(route('user-transfers.store'), [...$base, 'phone' => '081111111111'])->assertSessionHasErrors('phone');
        $this->post(route('user-transfers.store'), [...$base, 'from_account_id' => Account::withoutGlobalScope('owner')->where('user_id', $this->bob->id)->value('id')])
            ->assertSessionHasErrors('from_account_id');

        $this->assertEquals(1000, $mine->fresh()->balance);
        $this->assertSame(0, UserTransfer::count());
    }

    public function test_recipient_without_account_cannot_receive_rupiah(): void
    {
        $mine = $this->account($this->alice, 1000);

        $this->post(route('user-transfers.store'), ['kind' => 'rupiah', 'phone' => $this->bob->phone, 'from_account_id' => $mine->id, 'amount' => '500', 'pin' => '123456'])
            ->assertSessionHasErrors('phone');
        $this->assertEquals(1000, $mine->fresh()->balance);
    }

    public function test_crypto_moves_with_proportional_cost_and_full_send_removes_holding(): void
    {
        $h = CryptoHolding::create(['coin' => 'bitcoin', 'quantity' => '0.5', 'cost_basis' => '400000000']);
        $send = fn ($amount) => $this->post(route('user-transfers.store'), ['kind' => 'crypto', 'phone' => $this->bob->phone, 'crypto_holding_id' => $h->id, 'amount' => $amount, 'pin' => '123456']);

        $send('0.6')->assertSessionHasErrors('amount');
        $send('0.1250000001')->assertRedirect(route('user-transfers.index'));

        $h->refresh();
        $this->assertSame('0.3749999999', $h->quantity);
        $theirs = CryptoHolding::withoutGlobalScope('owner')->where('user_id', $this->bob->id)->first();
        $this->assertSame('0.1250000001', $theirs->quantity);
        $this->assertSame('100000000.08', $theirs->cost_basis); // 400jt x 0,1250000001 / 0,5
        $this->assertSame('Dari Alice W. L.', $theirs->note);
        $this->assertEquals(400000000, (float) $h->cost_basis + (float) $theirs->cost_basis); // modal tidak hilang

        $send('0.3749999999')->assertRedirect();
        $this->assertNull(CryptoHolding::find($h->id));
        $this->assertDatabaseHas('user_transfers', ['coin' => 'bitcoin', 'sender_id' => $this->alice->id]);
        $this->get(route('user-transfers.index'))->assertSee('-0,375 BTC'); // 8 desimal di tampilan
    }

    public function test_lookup_shows_masked_name_only(): void
    {
        $this->getJson(route('user-transfers.lookup', ['phone' => $this->bob->phone]))->assertOk()->assertExactJson(['name' => 'Bob S.']);
        $this->getJson(route('user-transfers.lookup', ['phone' => $this->alice->phone]))->assertStatus(422);
        $this->getJson(route('user-transfers.lookup', ['phone' => '081111111111']))->assertNotFound();
    }

    public function test_accounts_page_links_crypto_and_user_transfers(): void
    {
        CryptoHolding::create(['coin' => 'bitcoin', 'quantity' => '0.01']);

        $this->get(route('accounts.index'))->assertOk()
            ->assertSee('Aset Crypto')->assertSee('Rp 10.000.000')
            ->assertSee(route('crypto.index'))->assertSee(route('user-transfers.index'));
        $this->get(route('user-transfers.create'))->assertOk()->assertSee('Bitcoin');
    }
}
