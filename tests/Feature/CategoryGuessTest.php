<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryGuessTest extends TestCase
{
    use RefreshDatabase;

    private Account $bank;

    private int $food;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 100000]);
        $this->bank = Account::create(['name' => 'BCA', 'type' => 'bank', 'balance' => 1000000]);
        $this->food = Category::where('name', 'Makan & Minum')->value('id');
        Transaction::record(['account_id' => $this->bank->id, 'category_id' => $this->food, 'type' => 'expense',
            'amount' => 25000, 'description' => 'Kopi susu', 'transaction_date' => today()->toDateString()]);
    }

    public function test_guesses_category_and_account_from_similar_transaction(): void
    {
        $this->getJson(route('transactions.guess', ['type' => 'expense', 'description' => 'kopi susu']))
            ->assertOk()->assertExactJson(['category_id' => $this->food, 'account_id' => $this->bank->id]);
        // Kata pertama sama juga cukup
        $this->getJson(route('transactions.guess', ['type' => 'expense', 'description' => 'Kopi hitam']))
            ->assertJson(['category_id' => $this->food]);
    }

    public function test_no_guess_for_unknown_text_or_other_type(): void
    {
        $this->getJson(route('transactions.guess', ['type' => 'expense', 'description' => 'parkir']))->assertExactJson([]);
        $this->getJson(route('transactions.guess', ['type' => 'income', 'description' => 'kopi susu']))->assertExactJson([]);
        $this->getJson(route('transactions.guess', ['type' => 'lain', 'description' => '']))->assertJsonValidationErrors(['type', 'description']);
    }

    public function test_create_form_has_guess_script_but_edit_form_does_not(): void
    {
        $this->get(route('transactions.create'))->assertOk()->assertSee(route('transactions.guess'), false);
        $this->get(route('transactions.edit', Transaction::first()))->assertOk()->assertDontSee(route('transactions.guess'), false);
    }

    public function test_other_users_history_is_not_used(): void
    {
        $other = User::factory()->create(['phone' => '089999999996']);
        $this->actingAs($other);
        $this->getJson(route('transactions.guess', ['type' => 'expense', 'description' => 'kopi susu']))->assertExactJson([]);
    }
}
