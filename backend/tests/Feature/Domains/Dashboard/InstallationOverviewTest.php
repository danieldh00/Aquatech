<?php

namespace Tests\Feature\Domains\Dashboard;

use App\Domains\Quotes\Quote;
use App\Domains\Settings\Settings;
use App\Domains\Team\Role;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The start page "Installatie" (TAK-0351): counters, this week, accepted quotes without a work order, rights, modules, no amounts. */
final class InstallationOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // A Wednesday; the week runs until Sunday 8 March.
        $this->travelTo('2026-03-04 09:00:00');
    }

    public function test_it_needs_a_login_and_a_right_of_the_group(): void
    {
        $this->getJson('/api/installation')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/installation')->assertForbidden();
    }

    public function test_it_counts_and_lists_the_work_orders_of_this_week(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->workOrder('Vandaag laat', '2026-03-04', ['start_time' => '13:00']);
        $this->workOrder('Vandaag vroeg', '2026-03-04', ['start_time' => '08:00']);
        // Started on Monday, three work days: today is its last day.
        $this->workOrder('Loopt nog', '2026-03-02', ['days' => 3]);
        $this->workOrder('Vrijdag', '2026-03-06');
        $this->workOrder('Maandag voorbij', '2026-03-02');
        $this->workOrder('Volgende week', '2026-03-09');
        $this->workOrder('Afgezegd', '2026-03-04', ['status' => WorkOrder::CANCELLED]);
        $this->workOrder('Klaar vandaag', '2026-03-04', ['status' => WorkOrder::DONE, 'start_time' => '07:00']);
        $this->workOrder('Nog plannen', null);
        $this->workOrder('Weg', null, ['deleted_at' => now()]);
        $this->workOrder('Archief', null, ['archived_at' => now()]);

        $response = $this->getJson('/api/installation')->assertOk();

        $response->assertJsonPath('work_orders.counts', ['today' => 4, 'open' => 7, 'unplanned' => 1]);
        $this->assertSame(['Klaar vandaag', 'Vandaag vroeg', 'Vandaag laat', 'Loopt nog', 'Vrijdag'], array_column((array) $response->json('work_orders.week'), 'title'));
        $response->assertJsonPath('work_orders.week.3.day', '2026-03-04');
        $response->assertJsonPath('work_orders.week.4.day', '2026-03-06');
    }

    public function test_it_lists_accepted_quotes_without_a_work_order(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $waiting = $this->quote('Wacht', Quote::ACCEPTED);
        $this->quote('Handel', Quote::ACCEPTED, ['kind' => Quote::TRADE]);
        $this->quote('Verstuurd', Quote::SENT);
        $this->quote('Archief', Quote::ACCEPTED, ['archived_at' => now()]);
        $planned = $this->quote('Heeft werkorder', Quote::ACCEPTED);
        $this->workOrder('Van offerte', null, ['quote_id' => $planned->id]);
        $removed = $this->quote('Werkorder verwijderd', Quote::ACCEPTED);
        $this->workOrder('Verwijderd', null, ['quote_id' => $removed->id, 'deleted_at' => now()]);

        $response = $this->getJson('/api/installation')->assertOk();
        $response->assertJsonPath('quotes.count', 2);
        $this->assertEqualsCanonicalizing(['Wacht', 'Werkorder verwijderd'], array_column((array) $response->json('quotes.items'), 'title'));

        // The button of the row uses the existing route; the quote then leaves the list.
        $this->postJson('/api/workorders', ['quote_id' => $waiting->id])->assertCreated();
        $this->getJson('/api/installation')->assertOk()->assertJsonPath('quotes.count', 1)->assertJsonPath('quotes.items.0.title', 'Werkorder verwijderd');
    }

    public function test_every_block_follows_its_right_and_module(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->quote('Van een ander', Quote::ACCEPTED);

        // The fitter has no right on quotes.
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/installation')->assertOk()->assertJsonPath('quotes', null)->assertJsonPath('work_orders.counts.open', 0);

        // Without "all quotes" only the own ones.
        $seller = $this->userWith(['offertes.inzien', 'werkorders.inzien']);
        $this->actingAs($seller);
        $this->getJson('/api/installation')->assertOk()->assertJsonPath('quotes.count', 0);
        $this->quote('Eigen', Quote::ACCEPTED, ['owner_id' => $seller->id]);
        $this->getJson('/api/installation')->assertOk()->assertJsonPath('quotes.count', 1);

        // Only the planner: no lists at all.
        $this->actingAs($this->userWith(['plannen.inzien']));
        $this->getJson('/api/installation')->assertOk()->assertJsonPath('quotes', null)->assertJsonPath('work_orders', null);

        app(Settings::class)->set('modules', ['werkorders' => false]);
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/installation')->assertOk()->assertJsonPath('quotes', null)->assertJsonPath('work_orders', null);
    }

    public function test_it_has_no_amounts_and_stays_within_the_organisation(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $quote = $this->quote('Eigen offerte', Quote::ACCEPTED, ['total_cents' => 987654, 'excl_cents' => 816243]);
        $this->workOrder('Eigen klus', '2026-03-04');
        $foreign = $this->workOrder('Klus elders', '2026-03-04');
        $foreignQuote = $this->quote('Offerte elders', Quote::ACCEPTED);
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('work_orders')->where('id', $foreign->id)->update(['tenant_id' => $other]);
        DB::table('quotes')->where('id', $foreignQuote->id)->update(['tenant_id' => $other]);

        $body = (string) $this->getJson('/api/installation')->assertOk()->assertJsonPath('quotes.count', 1)->assertJsonPath('quotes.items.0.id', $quote->id)->getContent();
        $this->assertStringNotContainsString('elders', $body);
        foreach (['cents', 'price', 'rate', 'total', '987654', '816243'] as $word) {
            $this->assertStringNotContainsString($word, $body);
        }
    }

    /**
     * @param  list<string>  $rights
     */
    private function userWith(array $rights): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'rol-'.count($rights), 'name' => 'Rol '.count($rights), 'kind' => 'medewerker', 'rights' => $rights])->save();

        return User::factory()->withTwoFactor()->create(['role_id' => $role->id]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function workOrder(string $title, ?string $date, array $extra = []): WorkOrder
    {
        $workOrder = new WorkOrder;
        $workOrder->forceFill([
            'number' => 'WO-2026-'.str_pad((string) (WorkOrder::query()->count() + 1), 4, '0', STR_PAD_LEFT),
            'title' => $title, 'status' => $date === null ? WorkOrder::OPEN : WorkOrder::PLANNED, 'planned_date' => $date, 'customer' => ['name' => 'Familie Test'], 'data' => ['steps' => []], ...$extra,
        ])->save();

        return $workOrder;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function quote(string $title, string $status, array $extra = []): Quote
    {
        $quote = new Quote;
        $quote->forceFill([
            'number' => 'OF-2026-'.str_pad((string) (Quote::query()->count() + 1), 4, '0', STR_PAD_LEFT),
            'title' => $title, 'status' => $status, 'kind' => Quote::INSTALLATION, 'customer' => ['name' => 'Familie Test'], 'customer_name' => 'Familie Test', 'vat_breakdown' => ['vat' => []], 'quote_date' => '2026-03-01', 'valid_until' => '2026-04-01', ...$extra,
        ])->save();

        return $quote;
    }
}
