<?php

namespace Tests\Feature;

use App\Http\Controllers\SplitBillController;
use App\Models\Account;
use App\Models\Category;
use App\Models\Debt;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SplitBillTest extends TestCase
{
    use RefreshDatabase;

    public function test_split_bill_records_expense_and_receivables(): void
    {
        $this->actingAs($user = User::factory()->create());
        $user->categories()->createMany(Category::DEFAULTS);
        $account = Account::create(['name' => 'Dompet', 'type' => 'cash', 'balance' => 500000]);
        $food = Category::where('name', 'Makan & Minum')->first();
        $form = ['account_id' => $account->id, 'category_id' => $food->id, 'description' => 'Makan bareng', 'transaction_date' => '2026-12-20'];

        // 100.000 dibagi 3 orang (2 teman + saya): masing-masing 33.333, sisa 1 rupiah ditanggung pembayar
        $this->post(route('split-bills.store'), $form + ['amount' => 100000, 'people' => "Budi, sari\nBudi\n", 'include_me' => '1'])
            ->assertRedirect(route('debts.index'))
            ->assertSessionHas('success', 'Patungan dicatat: 2 teman masing-masing Rp 33.333.');

        $this->assertEquals(400000, $account->fresh()->balance);
        $this->assertEquals(100000, Transaction::firstOrFail()->amount);
        $this->assertSame(['Budi', 'sari'], Debt::orderBy('id')->pluck('person')->all());
        $this->assertTrue(Debt::all()->every(fn ($d) => $d->type === 'receivable' && (float) $d->amount === 33333.0 && $d->note === 'Patungan: Makan bareng'));

        // Tanpa saya: dibagi ke teman saja
        $this->post(route('split-bills.store'), $form + ['amount' => 90000, 'people' => 'Dimas, Eka', 'include_me' => '0']);
        $this->assertEquals(45000, Debt::where('person', 'Dimas')->value('amount'));

        // Validasi: kategori pemasukan ditolak, nama kosong ditolak, total terlalu kecil ditolak
        $income = Category::where('type', 'income')->first();
        $this->post(route('split-bills.store'), ['category_id' => $income->id] + $form + ['amount' => 1000, 'people' => 'A'])
            ->assertSessionHasErrors('category_id');
        $this->post(route('split-bills.store'), $form + ['amount' => 1000, 'people' => ' , '])->assertSessionHasErrors('people');
        $this->post(route('split-bills.store'), $form + ['amount' => 1, 'people' => 'A, B'])->assertSessionHasErrors('amount');
        $this->assertSame(4, Debt::count());

        // Akun milik pengguna lain ditolak
        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->post(route('split-bills.store'), $form + ['amount' => 1000, 'people' => 'A'])->assertSessionHasErrors(['account_id', 'category_id']);
        $this->get(route('debts.index'))->assertDontSee('Budi');
    }

    public function test_parse_people_limits(): void
    {
        $this->assertSame(['A', 'B'], SplitBillController::parsePeople("A,\n\nB, a"));
        $this->expectException(ValidationException::class);
        SplitBillController::parsePeople(implode(',', range(1, 21)));
    }
}
