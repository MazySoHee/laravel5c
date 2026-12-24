<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Debt;
use App\Models\RecurringTransaction;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->travelTo('2026-12-10 12:00:00');
        $this->cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 1000000]);
    }

    private function cat(string $name): int
    {
        return Category::where('name', $name)->value('id');
    }

    public function test_occurrences_follow_schedule(): void
    {
        $monthly = Subscription::create(['account_id' => $this->cash->id, 'category_id' => $this->cat('Makan & Minum'), 'name' => 'Spotify', 'amount' => 54990, 'cycle' => 'monthly', 'billing_day' => 31, 'next_billing_on' => '2026-12-31']);
        $this->assertSame(['2027-02-28'], array_map(fn ($d) => $d->toDateString(), $monthly->occurrencesIn(Carbon::parse('2027-02-01'), Carbon::parse('2027-02-28'))));

        $yearly = Subscription::create(['account_id' => $this->cash->id, 'category_id' => $this->cat('Makan & Minum'), 'name' => 'iCloud', 'amount' => 150000, 'cycle' => 'yearly', 'billing_day' => 5, 'next_billing_on' => '2027-03-05']);
        $this->assertSame([], $yearly->occurrencesIn(Carbon::parse('2027-04-01'), Carbon::parse('2027-04-30')));

        $rent = RecurringTransaction::create(['account_id' => $this->cash->id, 'category_id' => $this->cat('Transportasi'), 'type' => 'expense', 'amount' => 800000, 'description' => 'Kos', 'day_of_month' => 5, 'next_run_on' => '2027-01-05']);
        $this->assertSame([], $rent->occurrencesIn(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))); // Desember sudah dicatat
        $this->assertSame(['2027-03-05'], array_map(fn ($d) => $d->toDateString(), $rent->occurrencesIn(Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'))));
    }

    public function test_month_view_shows_daily_totals_and_schedule(): void
    {
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => $this->cat('Makan & Minum'), 'type' => 'expense', 'amount' => 25000, 'description' => 'Kopi', 'transaction_date' => '2026-12-03']);
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => $this->cat('Makan & Minum'), 'type' => 'expense', 'amount' => 1500000, 'description' => 'Belanja', 'transaction_date' => '2026-12-31']);
        Subscription::create(['account_id' => $this->cash->id, 'category_id' => $this->cat('Makan & Minum'), 'name' => 'Netflix', 'amount' => 186000, 'cycle' => 'monthly', 'billing_day' => 28, 'next_billing_on' => '2026-12-28']);
        RecurringTransaction::create(['account_id' => $this->cash->id, 'category_id' => $this->cat('Gaji'), 'type' => 'income', 'amount' => 5000000, 'description' => 'Gaji', 'day_of_month' => 25, 'next_run_on' => '2026-12-25']);
        Debt::create(['type' => 'payable', 'person' => 'Andi', 'amount' => 200000, 'due_date' => '2026-12-20']);
        Debt::create(['type' => 'payable', 'person' => 'Sudah Lunas', 'amount' => 1, 'due_date' => '2026-12-21', 'paid_at' => now()]);

        $this->get(route('calendar.index'))->assertOk()
            ->assertSee('Desember 2026')
            ->assertSee('-25rb')->assertSee('-1,5jt')
            ->assertSee('3 Desember, keluar Rp 25.000')
            ->assertSee('Netflix')->assertSee('Gaji')->assertSee('Bayar utang ke Andi')
            ->assertDontSee('Sudah Lunas')
            ->assertSee('Rp 386.000'); // tagihan keluar yang akan datang: Netflix + utang Andi

        $this->get(route('calendar.index', ['month' => '2026-12', 'date' => '2026-12-03']))
            ->assertSee('Kopi')->assertDontSee('Belanja');
    }

    public function test_navigates_months_and_validates_input(): void
    {
        $this->get(route('calendar.index', ['month' => '2027-02']))->assertOk()->assertSee('Februari 2027')
            ->assertSee(route('calendar.index', ['month' => '2027-01']))->assertSee(route('calendar.index', ['month' => '2027-03']));
        $this->get(route('calendar.index', ['month' => 'kemarin']))->assertSessionHasErrors('month');
    }

    public function test_other_users_data_is_not_shown(): void
    {
        Subscription::create(['account_id' => $this->cash->id, 'category_id' => $this->cat('Makan & Minum'), 'name' => 'Netflix', 'amount' => 186000, 'cycle' => 'monthly', 'billing_day' => 28, 'next_billing_on' => '2026-12-28']);
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => $this->cat('Makan & Minum'), 'type' => 'expense', 'amount' => 25000, 'description' => 'Kopi', 'transaction_date' => '2026-12-10']);

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->get(route('calendar.index'))->assertOk()->assertDontSee('Netflix')->assertDontSee('Kopi')->assertSee('Tidak ada transaksi atau jadwal');
    }
}
