<?php

namespace Tests\Feature;

use App\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavingsGoalTest extends TestCase
{
    use RefreshDatabase;

    public function test_goal_progress_deposit_and_monthly_need(): void
    {
        $this->travelTo('2026-12-13');
        $this->actingAs(User::factory()->create());

        $this->post(route('goals.store'), ['name' => 'Mudik', 'target_amount' => 3000000, 'saved_amount' => '', 'target_date' => '2027-02-20'])
            ->assertRedirect(route('goals.index'));
        $goal = SavingsGoal::firstOrFail();
        $this->assertEquals(0, $goal->saved_amount);
        $this->assertSame(1000000.0, $goal->monthlyNeeded()); // Des, Jan, Feb = 3 bulan

        $this->post(route('goals.deposit', $goal), ['amount' => 1200000])->assertSessionHas('success', 'Setoran dicatat.');
        $goal->refresh();
        $this->assertSame(40, $goal->pct());
        $this->assertSame(600000.0, $goal->monthlyNeeded());
        $this->get(route('goals.index'))->assertSee('40% terkumpul')->assertSee('Rp 600.000/bulan');

        $this->post(route('goals.deposit', $goal), ['amount' => 0])->assertSessionHasErrors('amount');
        $this->post(route('goals.deposit', $goal), ['amount' => 2000000])->assertSessionHas('success', 'Selamat, target "Mudik" tercapai!');
        $this->assertSame(100, $goal->fresh()->pct());
        $this->assertNull($goal->fresh()->monthlyNeeded());

        $this->put(route('goals.update', $goal), ['name' => 'Mudik 2027', 'target_amount' => 4000000, 'saved_amount' => 3200000])
            ->assertRedirect(route('goals.index'));
        $this->assertSame(80, $goal->fresh()->pct());

        // Pengguna lain tidak bisa melihat atau menyetor
        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $this->get(route('goals.edit', $goal))->assertNotFound();
        $this->post(route('goals.deposit', $goal), ['amount' => 1])->assertNotFound();
        $this->get(route('goals.index'))->assertDontSee('Mudik');
    }
}
