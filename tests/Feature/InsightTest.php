<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsightTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 10000000]);
        $this->travelTo('2026-12-10 12:00:00');
    }

    private function spend(string $category, int $amount, string $date): void
    {
        Transaction::record(['account_id' => $this->cash->id, 'type' => 'expense', 'amount' => $amount, 'transaction_date' => $date,
            'category_id' => Category::where('name', $category)->value('id')]);
    }

    public function test_compares_with_same_period_last_month(): void
    {
        $this->spend('Makan & Minum', 100000, '2026-11-05');
        $this->spend('Transportasi', 100000, '2026-11-08');
        $this->spend('Makan & Minum', 900000, '2026-11-20'); // di luar tanggal 1–10, tidak ikut dibandingkan
        $this->spend('Makan & Minum', 200000, '2026-12-03');
        $this->spend('Transportasi', 100000, '2026-12-09');

        $this->assertSame([
            ['icon' => 'arrow-up-circle', 'tone' => 'expense', 'title' => 'Pengeluaran naik 50%', 'sub' => 'Dibanding tanggal 1–10 November', 'amount' => 300000.0],
            ['icon' => 'trending-up', 'tone' => 'expense', 'title' => 'Makan & Minum naik 100%', 'sub' => 'Kategori yang paling naik dari bulan lalu', 'amount' => 200000.0],
            ['icon' => 'bar-chart', 'tone' => '', 'title' => 'Terbesar: Makan & Minum (67%)', 'sub' => 'Dari seluruh pengeluaran bulan ini', 'amount' => 200000.0],
        ], Transaction::insights());
    }

    public function test_spending_down_and_daily_average(): void
    {
        $this->spend('Transportasi', 500000, '2026-11-02');
        $this->spend('Transportasi', 250000, '2026-12-02');

        $tips = Transaction::insights();
        $this->assertSame('Pengeluaran turun 50%', $tips[0]['title']);
        $this->assertSame('income', $tips[0]['tone']);
        $this->assertSame('Rata-rata per hari', $tips[2]['title']);
        $this->assertSame(25000.0, $tips[2]['amount']);
    }

    public function test_no_insights_without_spending_this_month(): void
    {
        $this->spend('Transportasi', 500000, '2026-11-02');
        $this->assertSame([], Transaction::insights());
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Wawasan pengeluaran bulan ini'); // daftar wawasan kosong; kartu proyeksi tetap ada
    }

    public function test_dashboard_shows_only_own_insights(): void
    {
        $this->spend('Transportasi', 250000, '2026-12-02');
        $this->get(route('dashboard'))->assertSee('Wawasan Bulan Ini')->assertSee('Terbesar: Transportasi (100%)');

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->assertSame([], Transaction::insights());
        $this->get(route('dashboard'))->assertDontSee('Wawasan Bulan Ini');
    }

    public function test_short_previous_month_is_capped(): void
    {
        // 31 Maret dibandingkan 1–28 Februari
        $this->travelTo('2027-03-31 12:00:00');
        $this->spend('Transportasi', 100000, '2027-02-28');
        $this->spend('Transportasi', 200000, '2027-03-30');
        $this->assertSame('Dibanding tanggal 1–28 Februari', Transaction::insights()[0]['sub']);
    }
}
