<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Account $bank;
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-01-10'));
        $this->user = User::factory()->create(['email' => 'budi@example.com', 'email_verified_at' => now()]);
        $this->user->categories()->createMany(Category::DEFAULTS);
        $this->actingAs($this->user);
        $this->bank = Account::create(['name' => 'Bank', 'type' => 'bank', 'balance' => 1_000_000]);
        $this->category = Category::where('type', 'expense')->firstOrFail();
    }

    private function form(array $extra = []): array
    {
        return $extra + [
            'name' => 'Netflix', 'amount' => '54000', 'cycle' => 'monthly', 'next_billing_on' => '2026-01-31',
            'account_id' => $this->bank->id, 'category_id' => $this->category->id,
        ];
    }

    public function test_create_and_monthly_total(): void
    {
        $this->post(route('subscriptions.store'), $this->form())->assertRedirect(route('subscriptions.index'));
        $this->post(route('subscriptions.store'), $this->form(['name' => 'iCloud', 'amount' => '120000', 'cycle' => 'yearly']));

        // 54.000 + 120.000/12 = 64.000 per bulan
        $this->get(route('subscriptions.index'))->assertOk()->assertSee('Rp 64.000')->assertSee('Netflix')->assertSee('iCloud');
        $this->assertSame(31, Subscription::where('name', 'Netflix')->value('billing_day'));
        $this->assertEquals(1_000_000, $this->bank->fresh()->balance); // belum jatuh tempo
    }

    public function test_due_today_is_charged_immediately(): void
    {
        $this->post(route('subscriptions.store'), $this->form(['next_billing_on' => '2026-01-10']));

        $this->assertEquals(946_000, $this->bank->fresh()->balance);
        $this->assertSame('2026-02-10', Subscription::first()->next_billing_on->toDateString());
    }

    public function test_rejects_past_date_and_other_users_account(): void
    {
        $other = User::factory()->create();
        $otherAccount = Account::withoutGlobalScopes()->create(['user_id' => $other->id, 'name' => 'X', 'type' => 'bank', 'balance' => 0]);

        $this->post(route('subscriptions.store'), $this->form(['next_billing_on' => '2026-01-01', 'account_id' => $otherAccount->id]))
            ->assertSessionHasErrors(['next_billing_on', 'account_id']);
        $this->assertSame(0, Subscription::count());
    }

    public function test_billing_day_31_survives_february_and_yearly_cycle(): void
    {
        $sub = Subscription::create($this->form(['billing_day' => 31]));
        $this->assertSame('2026-02-28', $sub->nextAfter(Carbon::parse('2026-01-31'))->toDateString());
        $this->assertSame('2026-03-31', $sub->nextAfter(Carbon::parse('2026-02-28'))->toDateString());

        $sub->cycle = 'yearly';
        $this->assertSame('2027-01-31', $sub->nextAfter(Carbon::parse('2026-01-31'))->toDateString());
    }

    public function test_daily_command_charges_and_reminds(): void
    {
        Mail::fake();
        Subscription::create($this->form(['billing_day' => 31]));
        Subscription::create($this->form(['name' => 'Spotify', 'next_billing_on' => '2026-01-13', 'billing_day' => 13]));
        auth()->logout(); // perintah terjadwal berjalan tanpa pengguna login

        // H-3 Spotify: pengingat. Tanggal 31: Netflix ditagih.
        $this->artisan('sakuria:subscriptions')->expectsOutput('0 tagihan langganan dicatat, 1 email pengingat dikirim.');

        $this->travelTo(Carbon::parse('2026-01-31'));
        $this->artisan('sakuria:subscriptions')->expectsOutput('2 tagihan langganan dicatat, 0 email pengingat dikirim.');
        $this->assertEquals(1_000_000 - 54_000 - 54_000, $this->bank->fresh()->balance); // Spotify (13 Jan) terlewat, ikut dicatat
        $this->assertSame('2026-02-28', Subscription::where('name', 'Netflix')->first()->next_billing_on->toDateString());
    }

    public function test_category_in_use_cannot_be_deleted_and_account_deletion_works(): void
    {
        Subscription::create($this->form(['billing_day' => 31]));

        $this->delete(route('categories.destroy', $this->category))->assertSessionHas('error');
        $this->assertNotNull($this->category->fresh());

        $this->delete(route('account.destroy'), ['delete_pin' => '123456'])->assertRedirect(route('login'));
        $this->assertSame(0, Subscription::withoutGlobalScopes()->count());
    }
}
