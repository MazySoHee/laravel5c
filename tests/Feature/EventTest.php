<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventTest extends TestCase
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
    }

    private function add(string $desc, int $amount, string $date, string $category = 'Makan & Minum', string $type = 'expense'): void
    {
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::where('name', $category)->value('id'),
            'type' => $type, 'amount' => $amount, 'description' => $desc, 'transaction_date' => $date]);
    }

    public function test_tags_are_parsed_case_insensitively(): void
    {
        $this->assertSame(['liburanbali' => 'LiburanBali', 'mudik' => 'mudik'], Transaction::tagsIn('Hotel #LiburanBali dan #mudik, #a'));
        $this->assertSame([], Transaction::tagsIn(null));
    }

    public function test_events_total_across_categories(): void
    {
        $this->add('Hotel #LiburanBali', 1500000, '2026-12-20', 'Transportasi');
        $this->add('makan #liburanbali', 300000, '2026-12-21');
        $this->add('Kopi biasa', 25000, '2026-12-21');
        $this->add('Patungan teman #LiburanBali', 200000, '2026-12-22', 'Gaji', 'income');

        $this->get(route('events.index'))->assertOk()->assertSee('#LiburanBali')->assertSee('3 transaksi')->assertSee('Rp 1.800.000');
        $this->get(route('events.show', 'LIBURANBALI'))->assertOk()
            ->assertSee('Rp 1.800.000')->assertSee('+Rp 200.000')->assertSee('Transportasi')->assertDontSee('Kopi biasa');
        $this->get(route('events.show', 'tidakada'))->assertNotFound();
    }

    public function test_quick_add_keeps_the_tag(): void
    {
        $this->add('kopi #nongkrong', 20000, today()->toDateString());
        $this->post(route('transactions.quick'), ['quick' => 'kopi #nongkrong 25rb']);
        $this->assertSame(2, Transaction::where('description', 'like', '%#nongkrong%')->count());
        $this->get(route('events.show', 'nongkrong'))->assertSee('Rp 45.000');
    }

    public function test_other_users_events_are_hidden(): void
    {
        $this->add('Hotel #RapatKantor', 1500000, '2026-12-20');

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->get(route('events.index'))->assertOk()->assertDontSee('RapatKantor');
        $this->get(route('events.show', 'rapatkantor'))->assertNotFound();
    }
}
