<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Debt;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_fills_demo_account_with_consistent_balances_and_pages_render(): void
    {
        $this->travelTo('2026-12-20 10:00');
        $this->seed(DemoDataSeeder::class);
        $demo = User::where('phone', DemoDataSeeder::PHONE)->firstOrFail();
        $this->actingAs($demo);

        $this->assertGreaterThan(60, Transaction::count());
        $this->assertFalse(Transaction::where('transaction_date', '>', today()->toDateString())->exists());
        $this->assertTrue(Transaction::where('transaction_date', '<', today()->subMonths(2)->startOfMonth()->toDateString())->doesntExist());

        // Saldo kartu = saldo awal + semua transaksi, sama seperti bila dicatat lewat aplikasi
        $start = ['Dompet' => 300_000, 'BCA' => 2_500_000, 'GoPay' => 100_000];
        foreach (Account::all() as $account) {
            $sum = Transaction::where('account_id', $account->id)->get()->sum(fn ($t) => Transaction::delta($t->type, $t->amount))
                + Transfer::where('to_account_id', $account->id)->sum('amount') - Transfer::where('from_account_id', $account->id)->sum('amount');
            $this->assertEquals($start[$account->name] + $sum, (float) $account->balance, $account->name);
            $this->assertGreaterThan(0, (float) $account->balance, "{$account->name} tidak boleh minus");
        }

        foreach (['dashboard', 'transactions.index', 'reports.index', 'budgets.index', 'debts.index', 'goals.index', 'subscriptions.index', 'transfers.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('budgets.index'))->assertSee('Hiburan');
    }

    public function test_rerun_only_resets_demo_user(): void
    {
        $other = User::factory()->create(['phone' => '089999999996']);
        $this->actingAs($other);
        $account = Account::create(['name' => 'Milik orang lain', 'type' => 'cash', 'balance' => 50_000]);
        Debt::create(['type' => 'payable', 'person' => 'Andi', 'amount' => 10_000]);
        auth()->logout();

        $this->seed(DemoDataSeeder::class);
        $count = Transaction::withoutGlobalScopes()->count();
        $this->seed(DemoDataSeeder::class);

        $this->assertSame($count, Transaction::withoutGlobalScopes()->count()); // tidak menumpuk
        $this->assertSame(1, User::where('phone', DemoDataSeeder::PHONE)->count());
        $this->assertNotNull($account->fresh());
        $this->assertSame(1, Debt::withoutGlobalScopes()->where('user_id', $other->id)->count());
    }
}
