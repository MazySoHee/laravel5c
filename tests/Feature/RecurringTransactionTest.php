<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecurringTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_posts_monthly_and_catches_up_without_duplicates(): void
    {
        $this->travelTo('2026-12-13 08:00');
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 1000000]);
        $food = Category::where('name', 'Makan & Minum')->value('id');

        // Tipe kategori harus cocok
        $this->post(route('recurring.store'), [
            'type' => 'income', 'amount' => 1, 'account_id' => $bank->id, 'category_id' => $food, 'day_of_month' => 5,
        ])->assertSessionHasErrors('category_id');

        $this->post(route('recurring.store'), [
            'type' => 'expense', 'amount' => 300000, 'account_id' => $bank->id, 'category_id' => $food,
            'day_of_month' => 5, 'description' => 'Bayar kos',
        ])->assertRedirect(route('recurring.index'));

        $item = RecurringTransaction::firstOrFail();
        $this->assertSame('2027-01-05', $item->next_run_on->toDateString()); // tgl 5 sudah lewat bulan ini
        $this->assertSame(0, Transaction::count());
        $this->get(route('recurring.index'))->assertSee('Bayar kos');

        // Server mati sampai 6 Maret: Januari, Februari, Maret tercatat; dijalankan dua kali tetap tidak dobel
        auth()->logout();
        $this->travelTo('2027-03-06 00:10');
        $this->artisan('sakuria:recurring')->assertSuccessful();
        $this->artisan('sakuria:recurring')->assertSuccessful();

        $this->assertSame(['2027-01-05', '2027-02-05', '2027-03-05'],
            Transaction::orderBy('transaction_date')->pluck('transaction_date')->map->toDateString()->all());
        $this->assertSame($user->id, Transaction::first()->user_id);
        $this->assertEquals(100000, $bank->fresh()->balance);
        $this->assertSame('2027-04-05', $item->fresh()->next_run_on->toDateString());
    }

    public function test_due_today_posts_immediately_and_category_is_protected(): void
    {
        $this->travelTo('2026-12-13 08:00');
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
        $salary = Category::where('name', 'Gaji')->firstOrFail();

        $this->post(route('recurring.store'), [
            'type' => 'income', 'amount' => 5000000, 'account_id' => $bank->id, 'category_id' => $salary->id, 'day_of_month' => 13,
        ]);
        $this->assertEquals(5000000, $bank->fresh()->balance);

        $this->delete(route('categories.destroy', $salary))->assertSessionHas('error');
        $this->assertModelExists($salary);
    }
}
