<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataService;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * The access export and erasure reach every domain that holds personal data of a customer (Melding: TAK-0188):
 * one customer with data in every domain is erased, and afterwards no name, e-mail address, phone number or street
 * of the person is left anywhere in the database, except in the records the fiscal retention duty keeps.
 */
final class PersonDataCoverageTest extends TestCase
{
    use RefreshDatabase;

    private const string NAME = 'Petra Privégegevens';

    private const string EMAIL = 'petra.prive@voorbeeld.nl';

    private const string PHONE = '0611122233';

    private const string STREET = 'Geheimstraat';

    /**
     * Personal-data columns: a table with one of these must be covered by a PersonDataSource or listed below.
     */
    private const array PERSONAL_COLUMNS = [
        'email', 'phone', 'address', 'customer_name', 'delivery_address', 'billing_address', 'contact', 'contact_name',
        'contact_phone', 'contact_person', 'sent_to', 'dropship_proof_email',
    ];

    /** Tables with personal-data columns that do not hold data of customers, with the reason. */
    private const array EXEMPT_TABLES = [
        'suppliers' => 'business data of suppliers, not of customers',
        'supplier_contacts' => 'contact persons of suppliers, not of customers',
    ];

    public function test_every_table_with_personal_data_columns_is_covered_by_a_source(): void
    {
        $tables = self::strings(DB::table('information_schema.columns')
            ->where('table_schema', DB::raw('current_schema()'))
            ->whereIn('column_name', self::PERSONAL_COLUMNS)
            ->distinct()->orderBy('table_name')->pluck('table_name')->all());
        $covered = app(PersonDataService::class)->coveredTables();

        $missing = array_values(array_diff($tables, $covered, array_keys(self::EXEMPT_TABLES)));
        $this->assertSame([], $missing, 'Tables with personal data without a PersonDataSource (tag one in AppServiceProvider, or exempt it here with a reason).');
    }

    public function test_export_contains_every_domain(): void
    {
        [$customer] = $this->customerEverywhere();
        $this->actingAs(User::factory()->admin()->create());

        $bytes = (string) $this->get("/api/customers/{$customer->id}/privacy-export")->assertOk()->getContent();
        $file = tempnam(sys_get_temp_dir(), 'inzage');
        $this->assertIsString($file);
        file_put_contents($file, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $strings = (string) $zip->getFromName('xl/sharedStrings.xml');
        $sheets = '';
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            if (str_starts_with($name, 'xl/worksheets/')) {
                $sheets .= (string) $zip->getFromName($name);
            }
        }
        $zip->close();
        unlink($file);

        foreach (['Klant', 'Offertes', 'Werkorders', 'Meldingen', 'Beregeningsplannen', 'Ingestuurde tekeningen', 'Webshopbestellingen', 'Leveringen', 'Projectlijsten', 'Voorraadmeldingen', 'Facturen', 'Klantnotities'] as $sheet) {
            $this->assertStringContainsString('name="'.$sheet.'"', $workbook, "sheet {$sheet} missing");
        }
        // The person's data of the other domains is in the file (shared strings or inline).
        foreach (['WEB-PRIVE-1', 'OFF-PRIVE-1', 'WO-PRIVE-1', 'MLD-PRIVE-1', 'Tekening via website', 'Notitie-PRIVE-1', 'Aanleg '.self::NAME, 'Besproken met '.self::NAME, 'Sleutel ligt bij '.self::NAME, 'Smal pad langs '.self::STREET, 'Klep voor '.self::NAME, 'Pomp voor '.self::NAME, 'WINT-PRIVE-1', 'NL-PRIVE-1', 'RETB-PRIVE-1', 'FREF-PRIVE-1', 'MINT-PRIVE-1', 'TERM-PRIVE-1', 'PLAN-OFFERTE-1'] as $value) {
            $this->assertTrue(str_contains($strings, $value) || str_contains($sheets, $value), "{$value} missing in the export");
        }
    }

    public function test_open_work_order_order_and_melding_block_erasing(): void
    {
        [$customer] = $this->customerEverywhere(open: true);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson("/api/customers/{$customer->id}/anonymize-preview")->assertOk()
            ->assertJsonFragment(['Werkorder nog niet gereed of geannuleerd: WO-PRIVE-1'])
            ->assertJsonFragment(['Webshopbestelling nog niet verzonden of geannuleerd: WEB-PRIVE-1'])
            ->assertJsonFragment(['Melding nog in behandeling: MLD-PRIVE-1']);
    }

    public function test_erase_leaves_no_personal_data_outside_the_records_kept_for_retention(): void
    {
        [$customer, $kept] = $this->customerEverywhere();

        $counts = app(PersonDataService::class)->anonymize($customer);

        $this->assertSame(1, $counts['kept_invoices']);
        $this->assertSame(1, $counts['kept_debtors']);
        $this->assertSame(1, $counts['web_orders']);
        $this->assertSame(1, $counts['customer_notes']);
        $this->assertSame(1, $counts['work_order_photos']);
        $this->assertSame(1, $counts['shop_stock_alerts']);

        $leftovers = [];
        foreach ($this->tablesWithId() as $table) {
            foreach ([self::NAME, self::EMAIL, self::PHONE, self::STREET] as $needle) {
                // The whole row as text: every column, also inside jsonb.
                $ids = self::strings(DB::table($table, 'rij')->whereRaw('rij::text ilike ?', ['%'.$needle.'%'])->pluck('id')->all());
                foreach ($ids as $id) {
                    if (! in_array($id, $kept, true)) {
                        $leftovers[] = "{$table} {$id}: {$needle}";
                    }
                }
            }
        }
        $this->assertSame([], array_values(array_unique($leftovers)));

        // The kept final invoice and its debtor are unchanged.
        $this->assertSame(self::NAME, DB::table('invoices')->where('status', 'definitief')->value('customer_name'));
        $this->assertSame(0, DB::table('work_order_photos')->count());
        $this->assertSame(0, DB::table('plan_drawing_contacts')->count());
        $this->assertSame(0, DB::table('plans')->whereNotNull('background')->count());
        $this->assertSame(0, DB::table('plan_recognitions')->whereNotNull('corpus_image')->count());
        $this->assertSame(0, DB::table('web_orders')->whereNotNull('vat_number')->count());
        $this->assertSame(0, DB::table('shipment_transport_orders')->whereNotNull('carrier_label')->count());
        // The timeline and the delivery report keep what is not about the person.
        $this->assertSame(1, DB::table('plan_history')->where('action', 'bijgewerkt')->whereNull('snapshot')->count());
        $this->assertSame('2026-12-01', DB::table('work_orders')->value('data->report->completed_on'));
        $this->assertSame('Graven', DB::table('work_orders')->value('data->steps->0->title'));
        $this->assertSame(1, DB::table('work_order_hours')->count());
        $this->assertSame('Sproeier', DB::table('quote_lines')->where('line_key', 'r1')->value('description'));
        $this->assertSame(['Klep', '5500'], [DB::table('quote_lines')->where('line_key', 'r2')->value('installation->post->parts->0->description'), DB::table('quote_lines')->where('line_key', 'r2')->value('installation->calc->labour_cents')]);
        $this->assertSame('Pomp', DB::table('quotes')->value('installation->unplaced->0->description'));
        $this->assertSame(0, DB::table('web_order_slips')->count());
        $this->assertSame(0, DB::table('shop_project_lists')->count());
    }

    public function test_a_plan_that_is_also_behind_the_quote_of_another_customer_stays(): void
    {
        [$customer] = $this->customerEverywhere();
        $other = new Customer;
        $other->forceFill(['name' => 'Andere Klant'])->save();
        $planId = DB::table('quotes')->value('plan_id');
        $this->assertIsString($planId);
        DB::table('plans')->where('id', $planId)->update(['customer_name' => 'Andere Klant', 'title' => 'Tuin andere klant']);
        DB::table('quotes')->insert(['id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'number' => 'OFF-ANDER-1', 'customer_id' => $other->id, 'customer' => '{}',
            'customer_name' => 'Andere Klant', 'quote_date' => now(), 'valid_until' => now(), 'vat_breakdown' => '[]', 'status' => 'concept', 'plan_id' => $planId]);

        app(PersonDataService::class)->anonymize($customer);

        $this->assertSame('Tuin andere klant', DB::table('plans')->where('id', $planId)->value('title'));
    }

    public function test_an_open_invoice_warns_before_erasing_and_its_reminders_go_on(): void
    {
        [$customer] = $this->customerEverywhere();
        DB::table('invoices')->where('status', 'definitief')->update(['total_cents' => 12100]);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson("/api/customers/{$customer->id}/anonymize-preview")->assertOk()
            ->assertJsonPath('blockers', [])->assertJsonPath('warnings', ['Factuur F2026-0001: nog € 121,00 open.']);

        app(PersonDataService::class)->anonymize($customer);
        $this->assertFalse($customer->refresh()->reminders_off);

        DB::table('invoices')->where('status', 'definitief')->update(['status' => 'betaald', 'paid_at' => now()]);
        $this->getJson("/api/customers/{$customer->id}/anonymize-preview")->assertOk()->assertJsonPath('warnings', []);
    }

    /**
     * The string values of a plucked column.
     *
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }

    /**
     * Every table with an id column, without the audit log (append-only, holds no contact data) and framework tables.
     *
     * @return list<string>
     */
    private function tablesWithId(): array
    {
        return self::strings(DB::table('information_schema.columns')->where('table_schema', DB::raw('current_schema()'))->where('column_name', 'id')
            ->whereNotIn('table_name', ['audit_log', 'migrations', 'jobs', 'failed_jobs', 'job_batches'])->orderBy('table_name')->pluck('table_name')->all());
    }

    /**
     * One customer with a sign-in account and data in every domain. Returns the customer and the ids of the rows the
     * retention duty keeps (the final invoice, its reminder and its debtor).
     *
     * @return array{Customer, list<string>}
     */
    private function customerEverywhere(bool $open = false): array
    {
        $tenant = app(Tenancy::class)->id();
        $now = now();
        $account = User::factory()->create(['name' => self::NAME, 'email' => self::EMAIL, 'phone' => self::PHONE]);
        $customer = new Customer;
        $customer->forceFill(['name' => self::NAME, 'email' => self::EMAIL, 'phone' => self::PHONE, 'address' => self::STREET." 7\n8071 AA Nunspeet", 'user_id' => $account->id])->save();
        $snapshot = json_encode(['name' => self::NAME, 'email' => self::EMAIL, 'phone' => self::PHONE, 'address' => self::STREET.' 7', 'contact' => self::NAME]);
        $row = static fn (array $values): array => [...$values, 'id' => (string) Str::uuid(), 'tenant_id' => $tenant];

        $article = $row(['code' => 'PRIVE-ART', 'name' => 'Sproeier']);
        DB::table('articles')->insert($article);

        // Made by the staff and only linked through the quote (Melding: TAK-0531).
        $quotePlan = $row(['title' => 'PLAN-OFFERTE-1 '.self::NAME, 'customer_id' => null, 'owner_id' => null, 'customer_name' => self::NAME, 'address' => self::STREET.' 7',
            'data' => json_encode(['meta' => ['customer' => self::NAME]]), 'background' => 'data:image/png;base64,AAAA']);
        DB::table('plans')->insert($quotePlan);
        DB::table('plan_recognitions')->insert($row(['plan_id' => $quotePlan['id'], 'source' => 'plan', 'image_hash' => str_repeat('b', 64), 'model' => 'm', 'version' => '1',
            'corpus_image' => 'x', 'corpus_width' => 1, 'corpus_height' => 1, 'corpus_final' => json_encode(['meta' => ['customer' => self::NAME]]), 'created_at' => $now]));

        $quote = $row(['number' => 'OFF-PRIVE-1', 'customer_id' => $customer->id, 'customer' => $snapshot, 'customer_name' => self::NAME,
            'delivery_address' => self::STREET.' 9', 'quote_date' => $now, 'valid_until' => $now, 'vat_breakdown' => '[]', 'sent_to' => self::EMAIL,
            'status' => 'akkoord', 'acceptance' => json_encode(['answer' => 'akkoord', 'name' => self::NAME, 'ip' => '192.0.2.1', 'at' => $now->toIso8601String()])]);
        $quote += ['plan_id' => $quotePlan['id'], 'title' => 'Tuin '.self::NAME, 'plan_title' => 'Tuin '.self::NAME, 'reference' => self::NAME, 'intro' => 'Beste '.self::NAME,
            'internal_note' => 'Bel '.self::PHONE, 'discount_note' => 'Afgesproken met '.self::NAME];
        $quote['installation'] = json_encode(['hourly_rate_cents' => 5500, 'unplaced' => [['key' => 'u1', 'description' => 'Pomp', 'note' => 'Pomp voor '.self::NAME]]]);
        DB::table('quotes')->insert($quote);
        DB::table('quote_instalments')->insert($row(['quote_id' => $quote['id'], 'position' => 1, 'pct_bp' => 10000, 'moment' => 'akkoord', 'moment_name' => 'Akkoord', 'description' => 'TERM-PRIVE-1 '.self::NAME, 'events' => '[]']));
        DB::table('quote_lines')->insert($row(['quote_id' => $quote['id'], 'line_key' => 'r1', 'position' => 1, 'quantity_hundredths' => 100, 'unit_price_cents' => 0, 'amount_cents' => 0, 'vat_rate' => 21, 'description' => 'Sproeier', 'note' => 'Langs '.self::STREET]));
        DB::table('quote_lines')->insert($row(['quote_id' => $quote['id'], 'line_key' => 'r2', 'position' => 2, 'quantity_hundredths' => 100, 'unit_price_cents' => 0, 'amount_cents' => 0, 'vat_rate' => 21, 'section' => 'arbeid', 'description' => 'Leiding',
            'installation' => json_encode(['post' => ['kind' => 'materiaal_werk', 'situation' => 'anders', 'situation_text' => 'Sleutel ligt bij '.self::NAME, 'reason' => 'Smal pad langs '.self::STREET, 'parts' => [['key' => 'd1', 'description' => 'Klep', 'note' => 'Klep voor '.self::NAME]]], 'calc' => ['labour_cents' => 5500]])]));

        $workOrder = $row(['number' => 'WO-PRIVE-1', 'customer_id' => $customer->id, 'customer' => $snapshot, 'customer_name' => self::NAME,
            'address' => self::STREET.' 7', 'site_notes' => 'Bel '.self::PHONE, 'title' => 'Aanleg '.self::NAME, 'plan_title' => 'Tuin '.self::NAME,
            'instructions' => 'Sleutel bij '.self::STREET.' 9', 'internal_note' => 'Bel '.self::PHONE,
            'data' => json_encode(['report' => ['notes' => 'Besproken met '.self::NAME, 'signed_by' => self::NAME, 'completed_on' => '2026-12-01'],
                'posts' => [['id' => 'p1', 'name' => 'Leiding', 'note' => 'Sleutel bij '.self::NAME]], 'steps' => [['id' => 's1', 'title' => 'Graven', 'details' => 'Bel '.self::PHONE]],
                'materials' => [['id' => 'm1', 'description' => 'Sproeier', 'note' => 'Voor '.self::NAME]]]), 'sent_to' => self::EMAIL, 'status' => $open ? 'gepland' : 'gereed']);
        DB::table('work_orders')->insert($workOrder);
        DB::table('work_order_hours')->insert($row(['work_order_id' => $workOrder['id'], 'work_date' => $now, 'minutes' => 60, 'note' => 'Koffie bij '.self::NAME]));
        DB::table('work_order_materials')->insert($row(['work_order_id' => $workOrder['id'], 'used_on' => $now, 'quantity_hundredths' => 100, 'note' => 'Voor '.self::NAME]));
        DB::table('work_order_photos')->insert($row(['work_order_id' => $workOrder['id'], 'kind' => 'voor', 'caption' => 'Tuin '.self::NAME, 'mime' => 'image/jpeg',
            'width' => 1, 'height' => 1, 'size_bytes' => 1, 'image' => 'x', 'thumb' => 'x']));

        $request = $row(['number' => 'MLD-PRIVE-1', 'customer_id' => $customer->id, 'customer_name' => self::NAME, 'subject' => 'Lek bij '.self::STREET, 'note' => 'MINT-PRIVE-1 '.self::NAME,
            'description' => 'Bel '.self::PHONE, 'address' => self::STREET.' 7', 'phone' => self::PHONE, 'email' => self::EMAIL, 'status' => $open ? 'nieuw' : 'afgehandeld']);
        DB::table('service_requests')->insert($request);
        DB::table('customer_notes')->insert($row(['customer_id' => $customer->id, 'kind' => 'gesprek', 'body' => 'Notitie-PRIVE-1: bel '.self::NAME.' op '.self::PHONE, 'status' => 'nieuw', 'created_at' => $now, 'updated_at' => $now]));
        DB::table('service_request_photos')->insert($row(['request_id' => $request['id'], 'mime' => 'image/jpeg', 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'image' => 'x', 'thumb' => 'x']));

        $plan = $row(['title' => 'Tuin '.self::NAME, 'customer_id' => null, 'owner_id' => $account->id, 'customer_name' => self::NAME, 'address' => self::STREET.' 7',
            'data' => json_encode(['meta' => ['name' => 'Tuin '.self::NAME, 'customer' => self::NAME, 'address' => self::STREET.' 7']]), 'background' => 'data:image/png;base64,AAAA', 'submitted_via' => 'website']);
        DB::table('plans')->insert($plan);
        DB::table('plan_history')->insert($row(['plan_id' => $plan['id'], 'action' => 'bijgewerkt', 'title' => 'Tuin '.self::NAME, 'summary' => json_encode(['title' => 'Tuin '.self::NAME]),
            'snapshot' => $plan['data'], 'created_at' => $now, 'updated_at' => $now]));
        DB::table('plan_drawing_contacts')->insert($row(['plan_id' => $plan['id'], 'name' => self::NAME, 'email' => self::EMAIL, 'phone' => self::PHONE,
            'address' => self::STREET.' 7', 'question' => 'Tekening via website', 'consent_at' => $now]));

        $address = json_encode(['name' => self::NAME, 'company' => '', 'street' => self::STREET, 'house_number' => '7', 'postcode' => '8071 AA', 'city' => 'Nunspeet', 'country' => 'NL']);
        $order = $row(['number' => 'WEB-PRIVE-1', 'customer_id' => $customer->id, 'customer_group' => 'particulier', 'payment_method' => 'online', 'name' => self::NAME,
            'email' => self::EMAIL, 'phone' => self::PHONE, 'address' => $address, 'billing_address' => $address, 'shipping_method' => 'dpd', 'prices_excl' => false,
            'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'note' => 'Bel '.self::PHONE, 'dropshipping' => true, 'dropship_proof_email' => self::EMAIL,
            'internal_note' => 'WINT-PRIVE-1 '.self::NAME, 'vat_number' => 'NL-PRIVE-1', 'status' => $open ? 'nieuw' : 'verzonden']);
        DB::table('web_orders')->insert($order);
        DB::table('web_order_changes')->insert($row(['web_order_id' => $order['id'], 'actor_kind' => 'klant', 'actor_name' => self::NAME, 'summary' => '[]', 'total_before_cents' => 1210, 'total_after_cents' => 1210]));
        $supplier = $row(['name' => 'Leverancier']);
        DB::table('suppliers')->insert($supplier);
        DB::table('purchase_orders')->insert($row(['number' => 'IO-PRIVE-1', 'supplier_id' => $supplier['id'], 'web_order_id' => $order['id'], 'delivery_kind' => 'klant',
            'delivery_to' => json_encode(['name' => self::NAME, 'street' => self::STREET.' 7', 'postcode' => '8071 AA', 'city' => 'Nunspeet', 'country' => 'NL']), 'notes' => 'Bel '.self::PHONE]));
        DB::table('web_order_slips')->insert($row(['web_order_id' => $order['id'], 'name' => 'pakbon.pdf', 'pages' => 1, 'size' => 1, 'content_hash' => str_repeat('a', 64), 'data' => 'x']));
        DB::table('web_order_shipments')->insert($row(['web_order_id' => $order['id'], 'number' => 1, 'carrier' => 'dpd', 'label_pdf' => 'label '.self::STREET]));
        DB::table('web_returns')->insert($row(['web_order_id' => $order['id'], 'number' => 'RET-PRIVE-1', 'status' => 'afgerond', 'reason' => 'kapot', 'note' => 'Bel '.self::PHONE, 'decision_note' => 'RETB-PRIVE-1 '.self::NAME]));
        $shipment = $row(['web_order_id' => $order['id'], 'number' => 'LEV-PRIVE-1', 'status' => 'afgeleverd', 'transport_mode' => 'eigen', 'delivery_address' => self::STREET.' 7',
            'contact_name' => self::NAME, 'contact_phone' => self::PHONE]);
        DB::table('sales_shipments')->insert($shipment);
        DB::table('shipment_transport_orders')->insert($row(['sales_shipment_id' => $shipment['id'], 'supplier_id' => $supplier['id'], 'number' => 'TR-PRIVE-1', 'status' => 'verstuurd', 'amount_cents' => 0,
            'delivery_to' => self::NAME."\n".self::STREET.' 7', 'notes' => 'Bel '.self::PHONE, 'carrier_label' => 'label '.self::STREET]));
        DB::table('sales_shipment_mails')->insert($row(['sales_shipment_id' => $shipment['id'], 'moment' => 'gepland', 'sent_to' => self::EMAIL]));
        DB::table('shop_project_lists')->insert($row(['customer_id' => $customer->id, 'name' => 'Tuin '.self::NAME]));
        DB::table('order_drafts')->insert($row(['customer_id' => $customer->id, 'source' => 'telefoon', 'data' => json_encode(['name' => self::NAME])]));
        DB::table('shop_stock_alerts')->insert($row(['article_id' => $article['id'], 'email' => strtoupper(self::EMAIL), 'created_at' => $now]));

        $debtor = $row(['number' => 1, 'name' => self::NAME, 'email' => self::EMAIL, 'address' => self::STREET.' 7', 'customer_id' => $customer->id]);
        DB::table('debtors')->insert($debtor);
        $final = $row(['number' => 'F2026-0001', 'status' => 'definitief', 'customer_id' => $customer->id, 'debtor_id' => $debtor['id'], 'invoice_date' => $now,
            'due_date' => $now, 'customer' => $snapshot, 'customer_name' => self::NAME, 'vat_breakdown' => '[]', 'sent_to' => self::EMAIL, 'finalized_at' => $now]);
        DB::table('invoices')->insert($final);
        $reminder = $row(['invoice_id' => $final['id'], 'step_key' => 'herinnering', 'status' => 'verstuurd', 'sent_at' => $now, 'sent_to' => self::EMAIL]);
        DB::table('invoice_reminders')->insert($reminder);
        DB::table('invoices')->insert($row(['status' => 'concept', 'customer_id' => $customer->id, 'invoice_date' => $now, 'due_date' => $now,
            'customer' => $snapshot, 'customer_name' => self::NAME, 'vat_breakdown' => '[]', 'sent_to' => self::EMAIL,
            'reference' => 'FREF-PRIVE-1 '.self::NAME, 'intro' => 'Beste '.self::NAME, 'notes' => 'Werk aan de '.self::STREET, 'discount_note' => 'Afgesproken met '.self::NAME]));

        return [$customer->fresh() ?? $customer, self::strings([$final['id'], $reminder['id'], $debtor['id']])];
    }
}
