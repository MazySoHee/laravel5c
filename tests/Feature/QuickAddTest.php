<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickAddTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($this->user);
    }

    public function test_parses_common_amount_formats(): void
    {
        $cases = [
            'kopi 25rb' => ['expense', 25000, 'Kopi'],
            'Bensin 50.000' => ['expense', 50000, 'Bensin'],
            'beli 2 kopi 30k' => ['expense', 30000, 'Beli 2 kopi'],
            'servis motor 1,5jt' => ['expense', 1500000, 'Servis motor'],
            '+gaji 5 juta' => ['income', 5000000, 'Gaji'],
            'parkir Rp2.000' => ['expense', 2000, 'Parkir'],
            '+bonus 1.250.000' => ['income', 1250000, 'Bonus'],
            '15000' => ['expense', 15000, null],
            'jajan 12,5rb' => ['expense', 12500, 'Jajan'],
        ];
        foreach ($cases as $text => [$type, $amount, $desc]) {
            $this->assertSame(
                ['type' => $type, 'amount' => (float) $amount, 'description' => $desc],
                Transaction::parseQuick($text),
                $text,
            );
        }
        $this->assertNull(Transaction::parseQuick('kopi'));
    }

    public function test_saves_directly_using_category_and_account_of_similar_transaction(): void
    {
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 100000]);
        $cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 100000]);
        $food = Category::where('name', 'Makan & Minum')->value('id');
        Transaction::record(['account_id' => $cash->id, 'category_id' => $food, 'type' => 'expense',
            'amount' => 20000, 'description' => 'Kopi', 'transaction_date' => now()->subDay()->toDateString()]);

        $this->from(route('dashboard'))->post(route('transactions.quick'), ['quick' => 'kopi susu 25rb'])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('success', 'Tercatat: Kopi susu -Rp 25.000 · Makan & Minum · Dompet.');

        $tx = Transaction::latest('id')->first();
        $this->assertSame([$cash->id, $food, '25000.00', 'Kopi susu'], [$tx->account_id, $tx->category_id, $tx->amount, $tx->description]);
        $this->assertSame(now()->toDateString(), $tx->transaction_date->toDateString());
        $this->assertEquals(55000, $cash->fresh()->balance);
        $this->assertEquals(100000, $bank->fresh()->balance);
    }

    public function test_unknown_description_opens_prefilled_form(): void
    {
        Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);

        $this->post(route('transactions.quick'), ['quick' => '+freelance desain 750rb'])
            ->assertRedirect(route('transactions.create', ['type' => 'income']))
            ->assertSessionHas('info')
            ->assertSessionHasInput(['type' => 'income', 'amount' => 750000, 'description' => 'Freelance desain']);
        $this->assertSame(0, Transaction::count());
    }

    public function test_rejects_text_without_amount_and_requires_account(): void
    {
        $this->post(route('transactions.quick'), ['quick' => 'kopi 25rb'])->assertRedirect(route('accounts.create'));

        Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
        $this->post(route('transactions.quick'), ['quick' => 'kopi'])->assertSessionHasErrors('quick');
        $this->post(route('transactions.quick'), ['quick' => ''])->assertSessionHasErrors('quick');
        $this->assertSame(0, Transaction::count());
    }

    public function test_never_guesses_from_another_users_transactions(): void
    {
        $other = User::factory()->create(['phone' => '089999999996']);
        $this->actingAs($other);
        $other->categories()->createMany(Category::DEFAULTS);
        $acc = Account::create(['name' => 'Milik lain', 'type' => 'cash', 'balance' => 0]);
        Transaction::record(['account_id' => $acc->id, 'category_id' => Category::where('name', 'Makan & Minum')->value('id'),
            'type' => 'expense', 'amount' => 1000, 'description' => 'Kopi', 'transaction_date' => now()->toDateString()]);

        $this->actingAs($this->user);
        Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
        $this->post(route('transactions.quick'), ['quick' => 'kopi 25rb'])->assertRedirect(route('transactions.create', ['type' => 'expense']));
        $this->assertSame(1, Transaction::withoutGlobalScopes()->count());
    }

    public function test_dashboard_shows_quick_add_box(): void
    {
        $this->get(route('dashboard'))->assertOk()->assertSee('Catat cepat')->assertSee(route('transactions.quick'));
    }
}
