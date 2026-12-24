<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmergencyFundTest extends TestCase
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
        $this->cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 0]);
    }

    private function spend(int $amount, string $date): void
    {
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::where('name', 'Makan & Minum')->value('id'),
            'type' => 'expense', 'amount' => $amount, 'transaction_date' => $date]);
    }

    private function setBalance(int $balance): void
    {
        $this->cash->update(['balance' => $balance]);
    }

    public function test_months_from_average_of_last_full_months(): void
    {
        $this->spend(2000000, '2026-09-10');
        $this->spend(4000000, '2026-11-30');
        $this->spend(9000000, '2026-12-01'); // bulan berjalan tidak dihitung
        $this->spend(9000000, '2026-08-31'); // di luar 3 bulan
        $this->setBalance(12000000);

        $fund = Transaction::emergencyFund();
        $this->assertSame(3000000.0, $fund['monthly']); // Oktober kosong tidak ikut dirata-rata
        $this->assertSame(2, $fund['basis']);
        $this->assertSame(4.0, $fund['months']);
        $this->assertSame('ok', $fund['state']);

        $this->get(route('networth.index'))->assertSee('4,0 bulan')->assertSee('idealnya 6 bulan')->assertSee('Rp 6.000.000');
    }

    public function test_balance_adjustments_are_ignored_and_states(): void
    {
        $this->spend(1000000, '2026-11-05');
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::adjustment('expense')->id,
            'type' => 'expense', 'amount' => 5000000, 'transaction_date' => '2026-11-06']);

        $this->setBalance(2000000);
        $this->assertSame('low', Transaction::emergencyFund()['state']);
        $this->get(route('networth.index'))->assertSee('Masih kurang dari 3 bulan')->assertSee('Rp 1.000.000');

        $this->setBalance(7000000);
        $this->assertSame('safe', Transaction::emergencyFund()['state']);
        $this->get(route('networth.index'))->assertSee('Aman, sudah 6 bulan');
    }

    public function test_no_history_and_other_users_data(): void
    {
        $this->spend(1000000, '2026-11-05');

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->assertNull(Transaction::emergencyFund());
        $this->get(route('networth.index'))->assertOk()->assertSee('belum bisa dihitung');
    }
}
