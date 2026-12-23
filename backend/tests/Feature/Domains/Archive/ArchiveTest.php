<?php

namespace Tests\Feature\Domains\Archive;

use App\Domains\Archive\ArchiveKind;
use App\Domains\Klanten\Customer;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** Beheer > Archief: counts, bulk archiving by filter, restoring and removing for good with password and code. */
final class ArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function customer(string $name, ?string $archivedAt = null): string
    {
        $customer = new Customer;
        $customer->forceFill(['name' => $name, 'customer_group' => Customer::PRIVATE, 'archived_at' => $archivedAt])->save();

        return $customer->id;
    }

    private function plan(string $title, string $customer = 'Jansen'): string
    {
        /** @var string $id */
        $id = $this->postJson('/api/plans', ['data' => ['meta' => ['name' => $title, 'customer' => $customer, 'address' => 'Dorpsstraat 1'], 'areas' => [], 'elements' => [], 'sprinklers' => [], 'zones' => []]])->assertCreated()->json('id');

        return $id;
    }

    public function test_it_needs_beheer(): void
    {
        $this->getJson('/api/admin/archive')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/admin/archive')->assertForbidden();
        $this->getJson('/api/admin/archive/list?kind=plannen')->assertForbidden();
        $this->postJson('/api/admin/archive/preview', ['kinds' => ['plannen']])->assertForbidden();
        $this->postJson('/api/admin/archive/apply', ['kinds' => ['plannen']])->assertForbidden();
        $this->postJson('/api/admin/archive/restore', ['kind' => 'plannen', 'ids' => [(string) Str::uuid()]])->assertForbidden();
        $this->postJson('/api/admin/archive/purge', ['kind' => 'plannen'])->assertForbidden();
    }

    public function test_it_counts_previews_archives_and_restores(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->plan('Tuin Jansen');
        $this->plan('Tuin Pieters', 'Pieters');
        $this->customer('Klant zonder login');

        /** @var list<array{kind: string, active: int, archived: int}> $counts */
        $counts = $this->getJson('/api/admin/archive')->assertOk()->json('kinds');
        $this->assertSame(['plannen', 'offertes', 'werkorders', 'klanten', 'facturen', 'webshopbestellingen'], array_column($counts, 'kind'));
        $this->assertSame([2, 0], [$counts[0]['active'], $counts[0]['archived']]);

        $this->postJson('/api/admin/archive/preview', ['kinds' => ['plannen', 'klanten'], 'q' => 'jansen'])->assertOk()->assertJsonPath('total', 1);
        $this->postJson('/api/admin/archive/preview', ['kinds' => ['plannen'], 'before' => '2000-01-01'])->assertOk()->assertJsonPath('total', 0);
        $this->postJson('/api/admin/archive/preview', ['kinds' => ['nonsens']])->assertUnprocessable();

        $this->postJson('/api/admin/archive/apply', ['kinds' => ['plannen', 'klanten'], 'q' => 'jansen'])->assertOk()->assertJsonPath('total', 1);
        $this->postJson('/api/admin/archive/apply', ['kinds' => ['plannen', 'klanten']])->assertOk()->assertJsonPath('total', 2);

        $list = $this->getJson('/api/admin/archive/list?kind=plannen')->assertOk();
        $this->assertSame(2, $list->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/archive/list?kind=plannen&q=pieters')->json('total'));
        /** @var string $id */
        $id = $list->json('data.0.id');
        $this->postJson('/api/admin/archive/restore', ['kind' => 'plannen', 'ids' => [$id]])->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame(1, $this->getJson('/api/admin/archive/list?kind=plannen')->json('total'));
    }

    public function test_a_customer_with_a_login_or_a_record_of_another_organisation_stays_out(): void
    {
        $other = (string) Str::uuid();
        DB::table('tenants')->insert(['id' => $other, 'name' => 'Andere', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customers')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $other, 'name' => 'Vreemde klant', 'customer_group' => Customer::PRIVATE, 'archived_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $withLogin = new Customer;
        $withLogin->forceFill(['name' => 'Met login', 'customer_group' => Customer::PRIVATE, 'user_id' => $admin->id])->save();

        $this->postJson('/api/admin/archive/apply', ['kinds' => ['klanten']])->assertOk()->assertJsonPath('total', 0);
        $list = $this->getJson('/api/admin/archive/list?kind=klanten')->assertOk();
        $this->assertSame(0, $list->json('total'));
        $this->assertStringNotContainsString('Vreemde', (string) $list->getContent());
    }

    public function test_purge_needs_the_word_the_password_and_the_code(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $gone = $this->customer('Weg', now()->toIso8601String());
        $stays = $this->customer('Blijft');
        $code = app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP');
        $body = ['kind' => 'klanten', 'ids' => [$gone, $stays], 'confirm' => 'VERWIJDEREN', 'password' => 'password', 'code' => $code];

        $this->postJson('/api/admin/archive/purge', [...$body, 'confirm' => 'nee'])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson('/api/admin/archive/purge', [...$body, 'password' => 'fout'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/admin/archive/purge', [...$body, 'code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertDatabaseHas('customers', ['id' => $gone]);

        $this->postJson('/api/admin/archive/purge', $body)->assertOk()->assertJsonPath('removed', 1)->assertJsonPath('blocked', 0);
        $this->assertDatabaseMissing('customers', ['id' => $gone]);
        $this->assertDatabaseHas('customers', ['id' => $stays]);
    }

    public function test_a_customer_with_a_quote_or_plan_is_never_removed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $kept = $this->customer('Heeft plan', now()->toIso8601String());
        $planId = $this->plan('Tuin');
        DB::table('plans')->where('id', $planId)->update(['customer_id' => $kept]);

        $this->postJson('/api/admin/archive/purge', ['kind' => 'klanten', 'ids' => [$kept], 'confirm' => 'VERWIJDEREN', 'password' => 'password', 'code' => app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')])
            ->assertOk()->assertJsonPath('removed', 0)->assertJsonPath('blocked', 1);
        $this->assertDatabaseHas('customers', ['id' => $kept]);
        $this->assertSame($kept, DB::table('plans')->where('id', $planId)->value('customer_id'));
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function customerRecords(): array
    {
        return [
            'note' => ['customer_notes', ['kind' => 'gesprek', 'body' => 'Gebeld', 'status' => 'nieuw']],
            'price agreement' => ['customer_price_agreements', ['kind' => 'netto', 'net_price_cents' => 100]],
            'project list' => ['shop_project_lists', ['name' => 'Tuin']],
            'draft order' => ['order_drafts', ['source' => 'telefoon', 'data' => '{}']],
        ];
    }

    /** @param  array<string, mixed>  $values */
    #[DataProvider('customerRecords')]
    public function test_a_customer_with_own_records_is_never_removed(string $table, array $values): void
    {
        // Melding: TAK-0394. These rows went silently with the customer.
        $this->actingAs(User::factory()->admin()->create());
        $kept = $this->customer('Heeft gegevens', now()->toIso8601String());
        if ($table === 'customer_price_agreements') {
            $article = (string) Str::uuid();
            DB::table('articles')->insert(['id' => $article, 'tenant_id' => app(Tenancy::class)->id(), 'code' => 'KBI.1', 'name' => 'Knie']);
            $values = ['article_id' => $article, ...$values];
        }
        DB::table($table)->insert([...$values, 'id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'customer_id' => $kept, 'created_at' => now(), 'updated_at' => now()]);

        $this->purge('klanten', $kept)->assertOk()->assertJsonPath('removed', 0)->assertJsonPath('blocked', 1);
        $this->assertSame(1, DB::table($table)->where('customer_id', $kept)->count());
    }

    public function test_a_quote_with_a_shipment_is_never_removed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        /** @var string $quoteId */
        $quoteId = $this->postJson('/api/quotes', ['title' => 'Offerte', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'], 'lines' => [['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal']]])->assertCreated()->json('id');
        DB::table('sales_shipments')->insert(['id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'quote_id' => $quoteId, 'number' => 'ZV-1', 'status' => 'ingepland', 'transport_mode' => 'eigen']);
        DB::table('quotes')->where('id', $quoteId)->update(['archived_at' => now()]);

        $this->purge('offertes', $quoteId)->assertOk()->assertJsonPath('removed', 0)->assertJsonPath('blocked', 1);
        $this->assertDatabaseHas('sales_shipments', ['quote_id' => $quoteId]);
    }

    public function test_removing_a_plan_empties_its_timeline(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $planId = $this->plan('Tuin Jansen');
        DB::table('plan_history')->where('plan_id', $planId)->update(['snapshot' => '{"meta":{"customer":"Jansen"}}']);
        DB::table('plans')->where('id', $planId)->update(['archived_at' => now()]);

        $this->purge('plannen', $planId)->assertOk()->assertJsonPath('removed', 1);
        $this->assertDatabaseMissing('plans', ['id' => $planId]);
        $this->assertSame(0, DB::table('plan_history')->where('plan_id', $planId)->whereNotNull('snapshot')->count());
        $this->assertSame(0, DB::table('plan_history')->where('plan_id', $planId)->whereRaw("plan_history::text ilike '%jansen%'")->count());
    }

    public function test_every_foreign_key_to_an_archived_record_is_known(): void
    {
        foreach (ArchiveKind::REFERENCES as $kind => $references) {
            $known = [...array_column($references, 0), ...ArchiveKind::OWNED[$kind]];
            $pointing = DB::table('information_schema.referential_constraints as r')
                ->join('information_schema.key_column_usage as child', 'child.constraint_name', '=', 'r.constraint_name')
                ->join('information_schema.constraint_column_usage as parent', 'parent.constraint_name', '=', 'r.unique_constraint_name')
                ->whereRaw('child.constraint_schema = current_schema()')->where('parent.table_name', ArchiveKind::TABLES[$kind])
                ->distinct()->pluck('child.table_name')->all();
            $this->assertNotSame([], $pointing);
            $this->assertSame([], array_values(array_filter($pointing, static fn (mixed $table): bool => ! in_array($table, $known, true))), "Tables that point to {$kind} and would be emptied or lose the link: add them to ArchiveKind::REFERENCES or OWNED.");
        }
    }

    /** @return TestResponse<Response> */
    private function purge(string $kind, string $id): TestResponse
    {
        return $this->postJson('/api/admin/archive/purge', ['kind' => $kind, 'ids' => [$id], 'confirm' => 'VERWIJDEREN', 'password' => 'password', 'code' => app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')]);
    }

    public function test_a_plan_or_quote_that_a_work_order_points_to_is_never_removed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $planId = $this->plan('Tuin');
        /** @var string $quoteId */
        $quoteId = $this->postJson('/api/quotes', ['title' => 'Offerte', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com'], 'lines' => [['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal']]])->assertCreated()->json('id');
        /** @var string $workOrderId */
        $workOrderId = $this->postJson('/api/workorders', ['title' => 'Aanleg', 'customer' => ['name' => 'Jan Tuin']])->assertCreated()->json('id');
        DB::table('work_orders')->where('id', $workOrderId)->update(['plan_id' => $planId, 'quote_id' => $quoteId]);
        DB::table('plans')->where('id', $planId)->update(['archived_at' => now()]);
        DB::table('quotes')->where('id', $quoteId)->update(['archived_at' => now()]);
        $code = app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP');

        foreach ([['plannen', $planId, 'plans'], ['offertes', $quoteId, 'quotes']] as [$kind, $id, $table]) {
            // Fortify refuses a code from a time step it already accepted (since 1.45 it remembers the step per secret); forget it so the second call may reuse the code.
            Cache::forget('fortify.2fa_timestep.'.hash_hmac('sha256', 'JBSWY3DPEHPK3PXP', config()->string('app.key')));
            $this->postJson('/api/admin/archive/purge', ['kind' => $kind, 'ids' => [$id], 'confirm' => 'VERWIJDEREN', 'password' => 'password', 'code' => $code])
                ->assertOk()->assertJsonPath('removed', 0)->assertJsonPath('blocked', 1);
            $this->assertDatabaseHas($table, ['id' => $id]);
        }
    }

    /** @return array<string, mixed> */
    private function invoiceDraft(): array
    {
        return [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Dorpsstraat 1\n8071 AA Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
        ];
    }

    private function webOrder(string $number, string $status): string
    {
        $order = new WebOrder;
        $order->forceFill([
            'number' => $number, 'customer_group' => 'particulier', 'payment_method' => 'rekening', 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'shipping_method' => 'dpd', 'prices_excl' => false,
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'status' => $status,
        ])->save();

        return $order->id;
    }

    public function test_invoices_and_web_orders_archive_restore_and_leave_the_lists_but_are_never_purged(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        /** @var string $open */
        $open = $this->postJson('/api/invoices', $this->invoiceDraft())->json('id');
        $this->postJson("/api/invoices/{$open}/finalize")->assertOk();
        /** @var string $paid */
        $paid = $this->postJson('/api/invoices', $this->invoiceDraft())->json('id');
        $this->postJson("/api/invoices/{$paid}/finalize")->assertOk();
        $this->postJson("/api/invoices/{$paid}/paid", ['paid' => true, 'date' => '2026-02-03'])->assertOk();
        $new = $this->webOrder('WEB-2026-0001', WebOrder::NEW);
        $shipped = $this->webOrder('WEB-2026-0002', WebOrder::SHIPPED);

        // An open final invoice and a new order stay out of the archive; only finished ones go.
        $this->postJson('/api/admin/archive/apply', ['kinds' => ['facturen', 'webshopbestellingen']])->assertOk()->assertJsonPath('total', 2);
        $this->assertNotNull(DB::table('invoices')->where('id', $paid)->value('archived_at'));
        $this->assertNull(DB::table('invoices')->where('id', $open)->value('archived_at'));
        $this->assertNotNull(DB::table('web_orders')->where('id', $shipped)->value('archived_at'));
        $this->assertNull(DB::table('web_orders')->where('id', $new)->value('archived_at'));

        $this->getJson('/api/invoices')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $open);
        $this->getJson('/api/webshop/orders')->assertOk()->assertJsonPath('total', 1);
        $this->assertSame(1, $this->getJson('/api/admin/archive/list?kind=facturen')->json('total'));
        $this->assertSame(1, $this->getJson('/api/admin/archive/list?kind=webshopbestellingen&q=0002')->json('total'));

        // Never purged here: the archived rows are reported as blocked and stay.
        $code = app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP');
        $this->postJson('/api/admin/archive/purge', ['kind' => 'facturen', 'ids' => [$paid], 'confirm' => 'VERWIJDEREN', 'password' => 'password', 'code' => $code])
            ->assertOk()->assertJsonPath('removed', 0)->assertJsonPath('blocked', 1);
        $this->assertDatabaseHas('invoices', ['id' => $paid]);

        $this->postJson('/api/admin/archive/restore', ['kind' => 'facturen', 'ids' => [$paid]])->assertOk()->assertJsonPath('changed', 1);
        $this->postJson('/api/admin/archive/restore', ['kind' => 'webshopbestellingen', 'ids' => [$shipped]])->assertOk()->assertJsonPath('changed', 1);
        $this->getJson('/api/invoices')->assertJsonPath('total', 2);
        $this->getJson('/api/webshop/orders')->assertJsonPath('total', 2);
    }
}
