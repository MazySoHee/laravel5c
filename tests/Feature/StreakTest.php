<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StreakTest extends TestCase
{
    use RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->cash = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 0]);
    }

    private function at(string $when): void
    {
        $this->travelTo($when);
        $this->withSession(['pin_last_seen' => now()->timestamp]); // lompatan waktu tidak memicu kunci PIN
    }

    private function logOn(string $when): void
    {
        $this->at($when);
        Transaction::record(['account_id' => $this->cash->id, 'category_id' => Category::where('name', 'Makan & Minum')->value('id'),
            'type' => 'expense', 'amount' => 10000, 'transaction_date' => '2026-01-01']); // tanggal transaksi tidak berpengaruh
    }

    public function test_streak_counts_consecutive_logging_days(): void
    {
        $this->logOn('2026-12-20 09:00');
        $this->logOn('2026-12-22 09:00'); // 21 terlewat: runtutan putus
        $this->logOn('2026-12-23 20:00');
        $this->logOn('2026-12-24 08:00');
        $this->logOn('2026-12-24 21:00');

        $this->at('2026-12-24 22:00');
        $this->assertSame(['days' => 3, 'today' => true], Transaction::streak());
        $this->get(route('dashboard'))->assertSee('3 hari')->assertSee('hari ini sudah tercatat');

        // Besok belum mencatat: masih 3 hari, diingatkan
        $this->at('2026-12-25 10:00');
        $this->assertSame(['days' => 3, 'today' => false], Transaction::streak());
        $this->get(route('dashboard'))->assertSee('supaya tidak putus');

        // Lusa: putus
        $this->at('2026-12-26 10:00');
        $this->assertSame(0, Transaction::streak()['days']);
        $this->get(route('dashboard'))->assertDontSee('berturut-turut');
    }

    public function test_other_users_logging_does_not_count(): void
    {
        $this->logOn('2026-12-24 08:00');

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->assertSame(0, Transaction::streak()['days']);
        $this->get(route('dashboard'))->assertDontSee('berturut-turut');
    }
}
