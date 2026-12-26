<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Debt;
use App\Models\RecurringTransaction;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 10:00');
        $user = User::factory()->create();
        $user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($user);
        $bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 0]);
        $cat = Category::where('name', 'Transportasi')->value('id');
        Subscription::create(['account_id' => $bank->id, 'category_id' => $cat, 'name' => 'Netflix, Premium', 'amount' => 186000,
            'cycle' => 'monthly', 'billing_day' => 5, 'next_billing_on' => '2027-01-05']);
        RecurringTransaction::create(['account_id' => $bank->id, 'category_id' => $cat, 'type' => 'expense', 'amount' => 500000,
            'description' => 'Cicilan HP', 'day_of_month' => 13, 'next_run_on' => '2027-01-13', 'installments' => 3, 'remaining' => 2]);
        Debt::create(['type' => 'payable', 'person' => 'Andi', 'amount' => 250000, 'due_date' => '2027-02-01']);
    }

    public function test_export_contains_upcoming_schedule(): void
    {
        $res = $this->get(route('calendar.export'))->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="jadwal-sakuria.ics"');
        $ics = $res->getContent();

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $ics);
        $this->assertSame(12 + 2 + 1, substr_count($ics, 'BEGIN:VEVENT')); // 12 tagihan langganan, sisa 2 cicilan, 1 utang
        $this->assertStringContainsString('SUMMARY:Netflix\, Premium (-Rp 186.000)', $ics);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270113\r\n", $ics);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270213\r\n", $ics);
        $this->assertStringNotContainsString('20270313', $ics); // cicilan sudah lunas
        $this->assertStringContainsString('SUMMARY:Bayar utang ke Andi (-Rp 250.000)', $ics);

        $this->get(route('calendar.index'))->assertSee('Simpan jadwal ke kalender HP');
    }

    public function test_other_user_gets_empty_calendar(): void
    {
        $this->actingAs(User::factory()->create(['phone' => '089999999996']));
        $ics = $this->get(route('calendar.export'))->assertOk()->getContent();
        $this->assertSame(0, substr_count($ics, 'BEGIN:VEVENT'));
        $this->assertStringNotContainsString('Netflix', $ics);
    }
}
