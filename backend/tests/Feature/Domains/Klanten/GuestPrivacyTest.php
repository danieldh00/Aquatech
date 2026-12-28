<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Invoices\GuestRetention;
use App\Domains\Klanten\PersonData\PersonDataService;
use App\Domains\Planner\Drawing\GuestDrawingData;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Melding: TAK-0334. Webshop guests have no customer card: access, erase and retention find their orders, deliveries
 * and invoices by e-mail address; final invoices are kept for the tax retention duty.
 */
final class GuestPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const string NAME = 'Gerrit Gast';

    private const string EMAIL = 'gerrit.gast@voorbeeld.nl';

    public function test_guest_and_non_admin_are_refused(): void
    {
        $this->getJson('/api/customers/guest-privacy-export?email='.self::EMAIL)->assertUnauthorized();
        $this->postJson('/api/customers/guest-anonymize', [])->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/customers/guest-privacy-export?email='.self::EMAIL)->assertForbidden();
        $this->postJson('/api/customers/guest-anonymize', ['email' => self::EMAIL, 'confirm' => self::EMAIL, 'password' => 'password'])->assertForbidden();
    }

    public function test_input_is_validated(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/customers/guest-privacy-export')->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/customers/guest-anonymize', ['email' => self::EMAIL, 'confirm' => 'iemand@anders.nl', 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirm');
    }

    public function test_access_by_email_lists_the_guest_order_and_its_invoices(): void
    {
        $this->guestEverywhere();
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->get('/api/customers/guest-privacy-export?email='.strtoupper(self::EMAIL))->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));

        $sheets = [];
        foreach (app(PersonDataService::class)->guestSheets(self::EMAIL) as $sheet) {
            $sheets[$sheet->name] = array_map(static fn (array $row): string => implode('|', array_map(static fn (mixed $cell): string => (string) $cell, $row)), $sheet->rows);
        }
        // Two orders without an order date have no fixed order.
        $this->assertStringContainsString('WEB-GAST-1', implode("\n", $sheets['Gastbestellingen']));
        $this->assertStringContainsString('LEV-GAST-1', $sheets['Gastleveringen'][0]);
        $this->assertCount(2, $sheets['Gastfacturen']);
        $this->assertCount(1, $sheets['Gastvoorraadmeldingen']);
    }

    public function test_erase_by_email_anonymises_the_guest_and_keeps_the_final_invoice(): void
    {
        $this->guestEverywhere();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/customers/guest-anonymize', ['email' => self::EMAIL, 'confirm' => self::EMAIL, 'password' => 'fout'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertSame(self::NAME, DB::table('web_orders')->where('number', 'WEB-GAST-1')->value('name'));

        $this->postJson('/api/customers/guest-anonymize', ['email' => self::EMAIL, 'confirm' => self::EMAIL, 'password' => 'password'])
            ->assertOk()->assertJsonPath('counts.web_orders', 2)->assertJsonPath('counts.invoices', 1)->assertJsonPath('counts.kept_invoices', 1);

        $leftovers = [];
        foreach (['web_orders', 'web_order_slips', 'sales_shipments', 'sales_shipment_mails', 'shop_stock_alerts', 'invoices'] as $table) {
            // The orders of the other guest and of the customer with a card are fixtures of their own and stay as they are.
            foreach (DB::table($table, 'rij')->get() as $found) {
                $text = json_encode($found);
                $number = $found->number ?? '';
                if ($table === 'web_orders' && ! in_array($number, ['WEB-GAST-1', 'WEB-GAST-2'], true)) {
                    continue;
                }
                if (is_string($text) && (stripos($text, self::EMAIL) !== false || stripos($text, self::NAME) !== false)) {
                    $leftovers[] = $table.' '.(is_string($found->status ?? null) ? $found->status : '');
                }
            }
        }
        // Only the final invoice keeps the guest (fiscal retention).
        $this->assertSame(['invoices definitief'], $leftovers);
        $this->assertSame(0, DB::table('web_order_slips')->count());
        // Another guest and a customer order are untouched.
        $this->assertSame('Andere Gast', DB::table('web_orders')->where('number', 'WEB-ANDER-1')->value('name'));
    }

    public function test_an_open_guest_order_blocks_erasing_and_an_unknown_address_finds_nothing(): void
    {
        $this->guestEverywhere(open: true);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/customers/guest-anonymize', ['email' => self::EMAIL, 'confirm' => self::EMAIL, 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(self::NAME, DB::table('web_orders')->where('number', 'WEB-GAST-1')->value('name'));

        $this->postJson('/api/customers/guest-anonymize', ['email' => 'niemand@voorbeeld.nl', 'confirm' => 'niemand@voorbeeld.nl', 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_retention_anonymises_old_shipped_guest_orders_only(): void
    {
        $this->guestEverywhere();
        DB::table('web_orders')->whereIn('number', ['WEB-GAST-1', 'WEB-GAST-2', 'WEB-KLANT-1'])->update(['created_at' => now()->subDays(800)]);
        DB::table('web_orders')->where('number', 'WEB-ANDER-1')->update(['created_at' => now()->subDays(10)]);

        $this->assertSame([], app(GuestRetention::class)->run(0));
        $this->assertSame(self::NAME, DB::table('web_orders')->where('number', 'WEB-GAST-1')->value('name'));

        $counts = app(GuestRetention::class)->run(app(Settings::class)->int('guestOrderRetentionDays'));

        $this->assertSame(2, $counts['web_orders']);
        // The draft invoice of an old guest order is anonymised too; the final one is kept.
        $this->assertSame(1, $counts['invoices']);
        $this->assertSame(0, DB::table('invoices')->where('status', 'concept')->where('customer_name', self::NAME)->count());
        $this->assertNotSame(self::NAME, DB::table('web_orders')->where('number', 'WEB-GAST-1')->value('name'));
        $this->assertSame(0, DB::table('web_order_slips')->count());
        $this->assertSame('Andere Gast', DB::table('web_orders')->where('number', 'WEB-ANDER-1')->value('name'));
        $this->assertSame('Klant Met Kaart', DB::table('web_orders')->where('number', 'WEB-KLANT-1')->value('name'));
        // The final invoice is kept as it is.
        $this->assertSame(self::NAME, DB::table('invoices')->where('status', 'definitief')->value('customer_name'));
    }

    public function test_a_submitted_drawing_is_found_and_erased_by_email(): void
    {
        $plan = $this->drawing(self::EMAIL, self::NAME);
        $other = $this->drawing('ander@voorbeeld.nl', 'Andere Gast');
        $this->actingAs(User::factory()->admin()->create());

        $sheets = [];
        foreach (app(PersonDataService::class)->guestSheets(self::EMAIL) as $sheet) {
            $sheets[$sheet->name] = $sheet->rows;
        }
        $this->assertCount(1, $sheets['Gasttekeningen']);
        $this->assertContains(self::NAME, $sheets['Gasttekeningen'][0]);

        $body = ['email' => self::EMAIL, 'confirm' => self::EMAIL, 'password' => 'password'];
        $this->postJson('/api/customers/guest-anonymize', $body)->assertOk()->assertJsonPath('counts.plans', 1);

        $this->assertStringNotContainsString(self::NAME, (string) json_encode(DB::table('plans')->where('id', $plan)->first()));
        $this->assertSame(['ander@voorbeeld.nl'], DB::table('plan_drawing_contacts')->pluck('email')->all());
        $this->assertSame('Andere Gast', DB::table('plans')->where('id', $other)->value('customer_name'));
        // Nothing is left, so a second time finds nothing.
        $this->postJson('/api/customers/guest-anonymize', $body)->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_retention_anonymises_old_handled_drawings_without_a_quote(): void
    {
        $old = $this->drawing(self::EMAIL, self::NAME, days: 800);
        $quoted = $this->drawing(self::EMAIL, self::NAME, days: 800);
        $recent = $this->drawing(self::EMAIL, self::NAME, days: 10);
        DB::table('quotes')->insert(['id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'number' => 'OFF-GAST-1', 'customer' => '{}', 'customer_name' => self::NAME,
            'quote_date' => now(), 'valid_until' => now(), 'vat_breakdown' => '[]', 'status' => 'verzonden', 'plan_id' => $quoted]);

        $this->assertSame([], app(GuestDrawingData::class)->applyRetention(0));
        $this->assertSame(1, app(GuestDrawingData::class)->applyRetention(730)['plans']);

        $this->assertNotSame(self::NAME, DB::table('plans')->where('id', $old)->value('customer_name'));
        $this->assertSame(2, DB::table('plans')->whereIn('id', [$quoted, $recent])->where('customer_name', self::NAME)->count());
        $this->assertSame(0, app(GuestDrawingData::class)->applyRetention(730)['plans']);
    }

    /** A handled drawing of a visitor without an account; returns the id of its plan. */
    private function drawing(string $email, string $name, int $days = 0): string
    {
        $id = (string) Str::uuid();
        $tenant = app(Tenancy::class)->id();
        $at = now()->subDays($days);
        DB::table('plans')->insert(['id' => $id, 'tenant_id' => $tenant, 'title' => 'Tuin '.$name, 'customer_name' => $name, 'address' => 'Gastenstraat 3', 'data' => json_encode(['meta' => ['customer' => $name]]),
            'submitted_via' => 'openbaar', 'review_status' => 'goedgekeurd', 'created_at' => $at, 'updated_at' => $at]);
        DB::table('plan_drawing_contacts')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'plan_id' => $id, 'name' => $name, 'email' => $email, 'phone' => '0611122233',
            'address' => 'Gastenstraat 3', 'question' => 'Klopt dit?', 'consent_at' => $at]);

        return $id;
    }

    private function guestEverywhere(bool $open = false): void
    {
        $tenant = app(Tenancy::class)->id();
        $now = now();
        $row = static fn (array $values): array => [...$values, 'id' => (string) Str::uuid(), 'tenant_id' => $tenant];
        $address = json_encode(['name' => self::NAME, 'company' => '', 'street' => 'Gastenstraat', 'house_number' => '3', 'postcode' => '8071 AA', 'city' => 'Nunspeet', 'country' => 'NL']);
        $order = static fn (array $values): array => $row([...$values, 'customer_group' => 'particulier', 'payment_method' => 'online', 'address' => $address, 'billing_address' => $address,
            'shipping_method' => 'dpd', 'prices_excl' => false, 'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210]);

        $article = $row(['code' => 'GAST-ART', 'name' => 'Sproeier']);
        DB::table('articles')->insert($article);
        $guest = $order(['number' => 'WEB-GAST-1', 'customer_id' => null, 'name' => self::NAME, 'email' => self::EMAIL, 'phone' => '0611122233', 'status' => $open ? 'nieuw' : 'verzonden']);
        DB::table('web_orders')->insert($guest);
        DB::table('web_order_slips')->insert($row(['web_order_id' => $guest['id'], 'name' => 'pakbon.pdf', 'pages' => 1, 'size' => 1, 'content_hash' => str_repeat('a', 64), 'data' => 'x']));
        $shipment = $row(['web_order_id' => $guest['id'], 'number' => 'LEV-GAST-1', 'status' => 'afgeleverd', 'transport_mode' => 'eigen', 'delivery_address' => 'Gastenstraat 3',
            'contact_name' => self::NAME, 'contact_phone' => '0611122233']);
        DB::table('sales_shipments')->insert($shipment);
        DB::table('sales_shipment_mails')->insert($row(['sales_shipment_id' => $shipment['id'], 'moment' => 'gepland', 'sent_to' => self::EMAIL]));
        DB::table('shop_stock_alerts')->insert($row(['article_id' => $article['id'], 'email' => strtoupper(self::EMAIL), 'created_at' => $now]));

        $snapshot = json_encode(['name' => self::NAME, 'email' => self::EMAIL, 'address' => 'Gastenstraat 3']);
        DB::table('invoices')->insert($row(['number' => 'F2026-0900', 'status' => 'definitief', 'customer_id' => null, 'web_order_id' => $guest['id'], 'invoice_date' => $now, 'due_date' => $now,
            'customer' => $snapshot, 'customer_name' => self::NAME, 'vat_breakdown' => '[]', 'sent_to' => self::EMAIL, 'finalized_at' => $now]));
        $second = $order(['number' => 'WEB-GAST-2', 'customer_id' => null, 'name' => self::NAME, 'email' => self::EMAIL, 'status' => 'verzonden']);
        DB::table('web_orders')->insert($second);
        DB::table('invoices')->insert($row(['status' => 'concept', 'customer_id' => null, 'web_order_id' => $second['id'], 'invoice_date' => $now, 'due_date' => $now,
            'customer' => $snapshot, 'customer_name' => self::NAME, 'vat_breakdown' => '[]', 'sent_to' => self::EMAIL]));

        // Someone else: another guest, and an order of a customer with a card (with the same name as a trap for the retention).
        DB::table('web_orders')->insert($order(['number' => 'WEB-ANDER-1', 'customer_id' => null, 'name' => 'Andere Gast', 'email' => 'ander@voorbeeld.nl', 'status' => 'verzonden']));
        $customer = $row(['name' => 'Klant Met Kaart', 'email' => self::EMAIL]);
        DB::table('customers')->insert($customer);
        DB::table('web_orders')->insert($order(['number' => 'WEB-KLANT-1', 'customer_id' => $customer['id'], 'name' => 'Klant Met Kaart', 'email' => self::EMAIL, 'status' => 'verzonden']));
    }
}
