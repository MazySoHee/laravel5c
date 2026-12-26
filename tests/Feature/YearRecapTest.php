<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class YearRecapTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->travelTo('2026-12-26 12:00:00');
        $this->cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 0]);
    }

    private function add(string $type, string $category, int $amount, string $date, ?string $desc = null): void
    {
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::where('name', $category)->value('id'),
            'type' => $type, 'amount' => $amount, 'transaction_date' => $date, 'description' => $desc]);
    }

    public function test_recap_summarises_the_year(): void
    {
        $this->add('income', 'Gaji', 10000000, '2026-01-25');
        $this->add('expense', 'Makan & Minum', 300000, '2026-03-02');
        $this->add('expense', 'Makan & Minum', 200000, '2026-03-02');
        $this->add('expense', 'Transportasi', 2500000, '2026-07-14', 'Servis motor');
        $this->add('expense', 'Makan & Minum', 9000000, '2025-05-01'); // tahun lalu
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::adjustment('expense')->id,
            'type' => 'expense', 'amount' => 50000000, 'transaction_date' => '2026-08-01']);

        $recap = Transaction::yearRecap(2026);
        $this->assertSame(3000000.0, $recap['expense']);
        $this->assertSame(7000000.0, $recap['saved']);
        $this->assertSame(70, $recap['savedPct']);
        $this->assertSame(7, $recap['topMonth']);
        $this->assertSame(3, $recap['days']);
        $this->assertSame(4, $recap['count']);

        $this->get(route('recap.show', 2026))->assertOk()
            ->assertSee('4 transaksi')->assertSee('Rp 7.000.000')->assertSee('70%')
            ->assertSee('Juli')->assertSee('Servis motor')->assertSee('Turun 67% dari 2025');
    }

    public function test_default_year_empty_state_and_bounds(): void
    {
        $this->get(route('recap.show'))->assertOk()->assertSee('Belum ada transaksi di tahun 2026');
        $this->get(route('recap.show', 2027))->assertNotFound();
        $this->get(route('recap.show', 1999))->assertNotFound();
    }

    public function test_dashboard_shows_link_in_december(): void
    {
        $this->add('expense', 'Makan & Minum', 25000, '2026-12-20');
        $this->get(route('dashboard'))->assertSee('Rekap 2026 sudah siap');
        $this->travelTo('2027-03-01');
        $this->get(route('dashboard'))->assertDontSee('sudah siap');
    }

    public function test_other_users_data_is_not_included(): void
    {
        $this->add('expense', 'Makan & Minum', 25000, '2026-12-20', 'Kopi rahasia');

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->get(route('recap.show', 2026))->assertOk()->assertSee('Belum ada transaksi')->assertDontSee('Kopi rahasia');
    }
}
