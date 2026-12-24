<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\CryptoHolding;
use App\Models\Debt;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NetWorthTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->travelTo('2026-12-15 12:00:00');
        $this->cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 1000000]);
    }

    private function spend(int $amount, string $date): void
    {
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::where('name', 'Makan & Minum')->value('id'),
            'type' => 'expense', 'amount' => $amount, 'transaction_date' => $date]);
    }

    public function test_total_is_accounts_plus_crypto_plus_receivables_minus_debts(): void
    {
        Http::fake(['*coingecko*' => Http::response(['solana' => ['idr' => 2000000]])]);
        CryptoHolding::create(['coin' => 'solana', 'quantity' => 0.5]);
        Debt::create(['type' => 'receivable', 'person' => 'Budi', 'amount' => 300000]);
        Debt::create(['type' => 'payable', 'person' => 'Andi', 'amount' => 500000]);
        Debt::create(['type' => 'payable', 'person' => 'Lunas', 'amount' => 999999, 'paid_at' => now()]);

        // 1.000.000 + 1.000.000 + 300.000 − 500.000
        $this->get(route('networth.index'))->assertOk()
            ->assertSee('Rp 1.800.000')->assertSee('+Rp 300.000')->assertSee('-Rp 500.000')->assertDontSee('999.999');
    }

    public function test_history_rolls_back_transactions_and_debts(): void
    {
        $this->spend(200000, '2026-12-05');
        $this->spend(100000, '2026-11-20');
        $this->travelTo('2026-11-10');
        $debt = Debt::create(['type' => 'payable', 'person' => 'Andi', 'amount' => 50000]);
        $this->travelTo('2026-12-15 12:00:00');
        $debt->update(['paid_at' => now()]);

        $this->assertSame(700000.0, Account::totalAt(today()));
        $this->assertSame(900000.0, Account::totalAt(today()->subMonth()->endOfMonth()));    // November: sebelum belanja Desember
        $this->assertSame(1000000.0, Account::totalAt(today()->subMonths(2)->endOfMonth())); // Oktober
        $this->assertSame(50000.0, Debt::openAt(today()->subMonth()->endOfMonth())['payable']);
        $this->assertSame(0.0, Debt::openAt(today())['payable']);

        // November 900.000 − 50.000 utang = 850.000; dibanding Juli (1.000.000) turun 300.000
        $this->get(route('networth.index'))->assertOk()->assertSee('Rp 850.000')->assertSee('Turun')->assertSee('Rp 300.000');
    }

    public function test_other_users_data_is_not_counted(): void
    {
        Debt::create(['type' => 'payable', 'person' => 'Andi', 'amount' => 500000]);

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->get(route('networth.index'))->assertOk()->assertSee('Rp 0')->assertDontSee('500.000')->assertDontSee('1.000.000');
    }
}
