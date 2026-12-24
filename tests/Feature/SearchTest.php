<?php

namespace Tests\Feature;

use App\Http\Controllers\SearchController;
use App\Models\Account;
use App\Models\Category;
use App\Models\Debt;
use App\Models\SavingsGoal;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->cash = Account::create(['name' => 'Dompet Kopi', 'type' => 'cash', 'balance' => 1000000]);
    }

    private function spend(string $description, string $category = 'Makan & Minum'): void
    {
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::where('name', $category)->value('id'),
            'type' => 'expense', 'amount' => 25000, 'description' => $description, 'transaction_date' => today()->toDateString()]);
    }

    public function test_finds_matches_across_features(): void
    {
        $this->spend('Kopi susu');
        $this->spend('Bensin', 'Transportasi');
        Debt::create(['type' => 'payable', 'person' => 'Andi', 'amount' => 50000, 'note' => 'patungan kopi']);
        Subscription::create(['account_id' => $this->cash->id, 'category_id' => Category::where('name', 'Makan & Minum')->value('id'), 'name' => 'Kopi Langganan', 'amount' => 99000, 'cycle' => 'monthly', 'billing_day' => 1, 'next_billing_on' => today()->addMonth()]);
        SavingsGoal::create(['name' => 'Mesin kopi', 'target_amount' => 2000000]);

        $this->get(route('search', ['q' => 'KOPI']))->assertOk()
            ->assertSee('Kopi susu')->assertDontSee('Bensin')
            ->assertSee('Dompet Kopi')->assertSee('Andi')->assertSee('Kopi Langganan')->assertSee('Mesin kopi');

        // Cocok lewat nama kategori
        $this->get(route('search', ['q' => 'transport']))->assertSee('Bensin')->assertDontSee('Kopi susu');
    }

    public function test_short_wildcard_and_empty_queries(): void
    {
        $this->spend('Kopi');
        $this->get(route('search'))->assertOk()->assertDontSee('Ketik minimal');
        $this->get(route('search', ['q' => 'k']))->assertSee('Ketik minimal 2 huruf.')->assertDontSee('-Rp 25.000');
        $this->get(route('search', ['q' => '%%']))->assertSee('Tidak ada yang cocok');
        $this->get(route('search', ['q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
    }

    public function test_limits_transactions_and_links_to_history(): void
    {
        foreach (range(1, SearchController::LIMIT + 1) as $i) {
            $this->spend("Parkir {$i}");
        }
        $this->get(route('search', ['q' => 'parkir']))->assertSee('Lihat semua')->assertSee(route('transactions.index', ['q' => 'parkir']), false);
    }

    public function test_other_users_data_is_not_found(): void
    {
        $this->spend('Kopi rahasia');
        Debt::create(['type' => 'payable', 'person' => 'Andi Rahasia', 'amount' => 50000]);

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->get(route('search', ['q' => 'rahasia']))->assertOk()->assertSee('Tidak ada yang cocok')->assertDontSee('Kopi rahasia');
    }
}
