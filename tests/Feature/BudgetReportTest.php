<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetReportTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->account = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 0]);
    }

    private function spend(string $category, float $amount, ?string $date = null, string $type = 'expense'): void
    {
        Transaction::create([
            'account_id' => $this->account->id,
            'category_id' => Category::where('name', $category)->value('id'),
            'type' => $type, 'amount' => $amount,
            'transaction_date' => $date ?? now()->toDateString(),
        ]);
    }

    public function test_budget_status_thresholds(): void
    {
        $c = new Category(['monthly_budget' => 1000]);
        $this->assertSame('ok', $c->budgetStatus(799)['state']);
        $this->assertSame('warn', $c->budgetStatus(800)['state']);
        $this->assertSame('warn', $c->budgetStatus(1000)['state']);
        $this->assertSame('over', $c->budgetStatus(1001)['state']);
        $this->assertSame(-500.0, $c->budgetStatus(1500)['left']);
        $this->assertNull((new Category(['monthly_budget' => null]))->budgetStatus(100));
    }

    public function test_budget_is_saved_only_for_expense_categories(): void
    {
        $food = Category::where('name', 'Makan & Minum')->first();
        $this->put(route('categories.update', $food), ['name' => $food->name, 'type' => 'expense', 'monthly_budget' => 500000])
            ->assertSessionHasNoErrors();
        $this->assertEquals(500000, $food->fresh()->monthly_budget);

        $this->post(route('categories.store'), ['name' => 'Bonus', 'type' => 'income', 'monthly_budget' => 100])
            ->assertSessionHasNoErrors();
        $this->assertNull(Category::where('name', 'Bonus')->value('monthly_budget'));

        $this->put(route('categories.update', $food), ['name' => $food->name, 'type' => 'expense', 'monthly_budget' => 0])
            ->assertSessionHasErrors('monthly_budget');
    }

    public function test_budget_page_and_dashboard_warning(): void
    {
        Category::where('name', 'Makan & Minum')->update(['monthly_budget' => 100000]);
        Category::where('name', 'Transportasi')->update(['monthly_budget' => 50000]);

        $this->get(route('dashboard'))->assertSee('Semua anggaran aman');

        $this->spend('Makan & Minum', 120000);                       // 120% -> terlampaui
        $this->spend('Transportasi', 45000);                         // 90% -> hampir habis
        $this->spend('Transportasi', 99999, now()->subMonth()->toDateString()); // bulan lalu, tidak dihitung

        $this->get(route('budgets.index'))->assertOk()
            ->assertSeeInOrder(['Makan &amp; Minum', 'Terlampaui', 'Lebih Rp 20.000', 'Transportasi', 'Hampir habis', 'Sisa Rp 5.000'], false);
        $this->get(route('dashboard'))->assertSee('1 anggaran terlampaui, 1 hampir habis');
    }

    public function test_report_month_totals_and_trend(): void
    {
        $this->spend('Makan & Minum', 30000);
        $this->spend('Transportasi', 70000);
        $this->spend('Gaji', 1000000, type: 'income');
        $this->spend('Makan & Minum', 5000, now()->subMonths(2)->toDateString());

        $res = $this->get(route('reports.index'))->assertOk()
            ->assertSee('Rp 1.000.000')
            ->assertSee('Rp 100.000')
            ->assertSeeInOrder(['Transportasi', 'Rp 70.000', '70%', 'Makan &amp; Minum', 'Rp 30.000', '30%'], false);

        $trend = $res->viewData('trend');
        $this->assertCount(6, $trend);
        $this->assertSame(100000.0, $trend[5]['expense']);
        $this->assertSame(1000000.0, $trend[5]['income']);
        $this->assertSame(5000.0, $trend[3]['expense']);

        // Bulan lain & input tidak valid
        $this->get(route('reports.index', ['month' => now()->subMonths(2)->format('Y-m')]))->assertOk()->assertSee('Rp 5.000');
        $this->get(route('reports.index', ['month' => 'bukan-bulan']))->assertSessionHasErrors('month');
    }

    public function test_report_compares_with_previous_month(): void
    {
        $this->travelTo('2026-12-15');
        $this->spend('Makan & Minum', 100000, '2026-11-10');
        $this->spend('Transportasi', 50000, '2026-11-10');
        $this->spend('Gaji', 1000000, '2026-11-01', 'income');
        $this->spend('Makan & Minum', 130000);
        $this->spend('Transportasi', 40000);
        Category::create(['name' => 'Hiburan', 'type' => 'expense', 'icon' => 'gamepad']);
        $this->spend('Hiburan', 20000);
        $this->spend('Gaji', 1000000, type: 'income');

        // Pengeluaran 150.000 -> 190.000 = naik 27%; pemasukan sama
        $this->get(route('reports.index'))->assertOk()
            ->assertSee('naik 27% vs Nov')
            ->assertSee('sama dengan Nov')
            ->assertSeeInOrder(['Makan &amp; Minum', 'naik 30% vs Nov', 'Transportasi', 'turun 20% vs Nov', 'Hiburan', 'baru, Nov nihil'], false)
            ->assertSee('naik Rp 30.000', false);

        // Bulan tanpa data pembanding: tidak ada perbandingan
        $this->get(route('reports.index', ['month' => '2026-11']))->assertOk()
            ->assertDontSee('vs Okt')->assertDontSee('naik Rp');
    }
}
