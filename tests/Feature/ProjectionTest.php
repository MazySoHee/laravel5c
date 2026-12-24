<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectionTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->travelTo('2026-12-20 12:00:00');
        $this->cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 3000000]);
    }

    private function cat(string $name): int
    {
        return Category::where('name', $name)->value('id');
    }

    public function test_projects_balance_from_schedule_and_daily_spending(): void
    {
        $food = $this->cat('Makan & Minum');
        // Belanja harian Rp 2.000.000 selama 20 hari = Rp 100.000/hari
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => $food, 'type' => 'expense', 'amount' => 2000000, 'description' => 'Belanja', 'transaction_date' => '2026-12-05']);
        // Tagihan yang sudah tercatat bulan ini tidak ikut rata-rata harian
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => $food, 'type' => 'expense', 'amount' => 54990, 'description' => 'Langganan Spotify', 'transaction_date' => '2026-12-02']);
        Subscription::create(['account_id' => $this->cash->id, 'category_id' => $food, 'name' => 'Spotify', 'amount' => 54990, 'cycle' => 'monthly', 'billing_day' => 2, 'next_billing_on' => '2027-01-02']);
        Subscription::create(['account_id' => $this->cash->id, 'category_id' => $food, 'name' => 'Netflix', 'amount' => 186000, 'cycle' => 'monthly', 'billing_day' => 28, 'next_billing_on' => '2026-12-28']);
        RecurringTransaction::create(['account_id' => $this->cash->id, 'category_id' => $this->cat('Gaji'), 'type' => 'income', 'amount' => 5000000, 'description' => 'Gaji', 'day_of_month' => 25, 'next_run_on' => '2026-12-25']);
        RecurringTransaction::create(['account_id' => $this->cash->id, 'category_id' => $this->cat('Transportasi'), 'type' => 'expense', 'amount' => 300000, 'description' => 'Cicilan motor', 'day_of_month' => 20, 'next_run_on' => '2026-12-20']);
        // Jadwal bulan depan tidak dihitung
        RecurringTransaction::create(['account_id' => $this->cash->id, 'category_id' => $this->cat('Transportasi'), 'type' => 'expense', 'amount' => 999999, 'description' => 'Kos', 'day_of_month' => 1, 'next_run_on' => '2027-01-01']);

        $this->assertSame([
            'balance' => 945010.0, 'income' => 5000000.0, 'bills' => 486000.0,
            'perDay' => 100000.0, 'days' => 11, 'daily' => 1100000.0,
            'end' => 945010.0 + 5000000 - 486000 - 1100000,
        ], Transaction::projection());

        $this->get(route('dashboard'))->assertSee('Perkiraan saldo 31 Desember')->assertSee('Rp 4.359.010');
    }

    public function test_warns_when_balance_runs_out(): void
    {
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => $this->cat('Makan & Minum'), 'type' => 'expense', 'amount' => 2800000, 'transaction_date' => '2026-12-10']);

        $this->assertSame(-1340000.0, Transaction::projection()['end']); // 200.000 - 140.000 x 11 hari
        $this->get(route('dashboard'))->assertSee('Saldo diperkirakan tidak cukup sampai akhir bulan');
    }

    public function test_last_day_has_no_daily_spending_left(): void
    {
        $this->travelTo('2026-12-31 20:00:00');
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => $this->cat('Makan & Minum'), 'type' => 'expense', 'amount' => 310000, 'transaction_date' => '2026-12-31']);

        $p = Transaction::projection();
        $this->assertSame([0, 10000.0, 2690000.0], [$p['days'], $p['perDay'], $p['end']]);
    }

    public function test_hidden_without_accounts_and_isolated_per_user(): void
    {
        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Perkiraan saldo');
        $this->assertSame(0.0, Transaction::projection()['balance']);
    }
}
