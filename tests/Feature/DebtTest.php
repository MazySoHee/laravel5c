<?php

namespace Tests\Feature;

use App\Models\Debt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DebtTest extends TestCase
{
    use RefreshDatabase;

    public function test_debt_crud_totals_overdue_and_paid(): void
    {
        $this->travelTo('2026-12-20');
        $this->actingAs($owner = User::factory()->create());

        $this->post(route('debts.store'), ['type' => 'payable', 'person' => 'Budi', 'amount' => 50000, 'due_date' => '2026-12-10'])
            ->assertRedirect(route('debts.index'));
        $this->post(route('debts.store'), ['type' => 'receivable', 'person' => 'Sari', 'amount' => 120000, 'note' => 'pinjam buku'])
            ->assertRedirect(route('debts.index'));
        $this->post(route('debts.store'), ['type' => 'lainnya', 'person' => '', 'amount' => 0])
            ->assertSessionHasErrors(['type', 'person', 'amount']);

        $budi = Debt::where('person', 'Budi')->firstOrFail();
        $this->assertTrue($budi->isOverdue());
        $this->get(route('debts.index'))
            ->assertSee('Utang ke Budi')->assertSee('Lewat jatuh tempo')
            ->assertSee('Piutang dari Sari')->assertSee('Rp 70.000'); // bersih 120.000 - 50.000

        // Lunas: keluar dari total dan tidak lagi terlambat; bisa dibatalkan
        $this->post(route('debts.paid', $budi))->assertSessionHas('success', 'Ditandai lunas.');
        $this->assertFalse($budi->fresh()->isOverdue());
        $this->get(route('debts.index'))->assertSee('Rp 120.000')->assertDontSee('Lewat jatuh tempo');
        $this->post(route('debts.paid', $budi))->assertSessionHas('success', 'Ditandai belum lunas.');
        $this->assertNull($budi->fresh()->paid_at);

        $this->put(route('debts.update', $budi), ['type' => 'payable', 'person' => 'Budi S', 'amount' => 75000])
            ->assertRedirect(route('debts.index'));
        $this->assertEquals(75000, $budi->fresh()->amount);

        // Pengguna lain tidak bisa melihat atau mengubah
        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->get(route('debts.edit', $budi))->assertNotFound();
        $this->post(route('debts.paid', $budi))->assertNotFound();
        $this->delete(route('debts.destroy', $budi))->assertNotFound();
        $this->get(route('debts.index'))->assertDontSee('Budi');

        $this->actingAs($owner);
        $this->delete(route('debts.destroy', $budi))->assertRedirect(route('debts.index'));
        $this->assertSame(1, Debt::count());
    }
}
