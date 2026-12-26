<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InstallmentTest extends TestCase
{
    use RefreshDatabase;

    private Account $bank;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-13 08:00');
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $this->bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 10000000]);
        $this->category = Category::where('name', 'Transportasi')->value('id');
    }

    private function store(array $extra = []): TestResponse
    {
        return $this->post(route('recurring.store'), $extra + [
            'type' => 'expense', 'amount' => 500000, 'account_id' => $this->bank->id, 'category_id' => $this->category,
            'description' => 'Cicilan HP', 'day_of_month' => 13, 'installments' => 3,
        ]);
    }

    public function test_installment_pays_exact_count_then_stops(): void
    {
        $this->store()->assertSessionHas('success', 'Cicilan 3 kali disimpan.');
        $item = RecurringTransaction::first();
        $this->assertSame(2, $item->remaining); // tanggal 13 = hari ini, langsung dibayar
        $this->assertSame('2027-02-13', $item->lastRunOn()->toDateString());
        $this->get(route('recurring.index'))->assertSee('Cicilan 1 dari 3 lunas')->assertSee('sisa Rp 1.000.000')->assertSee('selesai Feb 2027');

        // Kalender hanya menampilkan sisa pembayaran
        $this->assertCount(1, $item->occurrencesIn(Carbon::parse('2027-02-01'), Carbon::parse('2027-02-28')));
        $this->assertCount(0, $item->occurrencesIn(Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31')));

        // Setahun kemudian: tetap hanya 3 kali tercatat, lalu jadwal selesai
        $this->travelTo('2027-12-20');
        $this->artisan('sakuria:recurring')->assertSuccessful();
        $this->assertSame(3, Transaction::where('description', 'Cicilan HP')->count());
        $this->assertSame(8500000.0, (float) $this->bank->fresh()->balance);
        $this->assertSame(0, RecurringTransaction::count());
    }

    public function test_without_count_repeats_forever_and_validation(): void
    {
        $this->store(['installments' => null]);
        $this->assertNull(RecurringTransaction::first()->remaining);
        $this->store(['installments' => 0])->assertSessionHasErrors('installments');
        $this->store(['installments' => 361])->assertSessionHasErrors('installments');
    }

    public function test_other_user_cannot_see_or_stop_installment(): void
    {
        $this->store();
        $item = RecurringTransaction::first();

        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->get(route('recurring.index'))->assertDontSee('Cicilan HP');
        $this->delete(route('recurring.destroy', $item))->assertNotFound();
    }
}
