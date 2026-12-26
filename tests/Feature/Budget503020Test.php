<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Budget503020Test extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 12:00');
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->cash = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
        Category::create(['name' => 'Hiburan', 'type' => 'expense', 'icon' => 'gamepad']);
    }

    private function add(string $category, string $type, int $amount, string $date): void
    {
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::where('name', $category)->value('id'),
            'type' => $type, 'amount' => $amount, 'transaction_date' => $date]);
    }

    public function test_plan_splits_income_and_applies_budgets(): void
    {
        foreach (['2026-09', '2026-10', '2026-11'] as $m) {
            $this->add('Gaji', 'income', 6000000, "$m-25");
            $this->add('Makan & Minum', 'expense', 1500000, "$m-10");
            $this->add('Transportasi', 'expense', 500000, "$m-11");
            $this->add('Hiburan', 'expense', 300000, "$m-12");
        }
        $this->add('Gaji', 'income', 99000000, '2026-12-01'); // bulan berjalan tidak dihitung

        $plan = Category::plan503020();
        $this->assertSame(6000000.0, $plan['income']);
        $this->assertSame(3000000.0, $plan['needs']['limit']);
        $this->assertSame(1200000.0, $plan['savings']);

        $this->get(route('budgets.index'))->assertSee('Saran 50/30/20')->assertSee('Rp 6.000.000')->assertSee('Rp 1.800.000');

        $this->post(route('budgets.apply'))->assertSessionHas('success', 'Anggaran 50/30/20 diterapkan ke 3 kategori.');
        // Kebutuhan 3 jt dibagi sebanding 1,5 jt : 0,5 jt
        $this->assertSame(2250000.0, (float) Category::where('name', 'Makan & Minum')->value('monthly_budget'));
        $this->assertSame(750000.0, (float) Category::where('name', 'Transportasi')->value('monthly_budget'));
        $this->assertSame(1800000.0, (float) Category::where('name', 'Hiburan')->value('monthly_budget'));
    }

    public function test_no_income_means_no_plan(): void
    {
        $this->assertNull(Category::plan503020());
        $this->get(route('budgets.index'))->assertDontSee('Saran 50/30/20');
        $this->post(route('budgets.apply'))->assertSessionHas('error');
    }

    public function test_other_users_budgets_untouched(): void
    {
        $this->add('Gaji', 'income', 6000000, '2026-11-25');
        $this->add('Makan & Minum', 'expense', 1000000, '2026-11-10');

        $other = User::factory()->create(['phone' => '089999999996']);
        $other->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($other);
        $this->assertNull(Category::plan503020());
        $this->post(route('budgets.apply'))->assertSessionHas('error');
        $this->assertSame(0, Category::withoutGlobalScopes()->where('monthly_budget', '>', 0)->count());
    }
}
