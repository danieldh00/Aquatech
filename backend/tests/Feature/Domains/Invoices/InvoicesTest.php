<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceMail;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\Debtor;
use App\Domains\Settings\Modules;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLevel;
use App\Models\User;
use App\Support\Spreadsheet\ZipReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\ConfiguresMail;
use Tests\Support\PdfText;
use Tests\TestCase;

/**
 * The invoices API: drafts, gapless numbering, credit notes, paid, PDF, mail, export and settings (ADR 0050).
 */
final class InvoicesTest extends TestCase
{
    use ConfiguresMail;
    use RefreshDatabase;
    use StockTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureMail();
    }

    public function test_routes_need_sign_in_and_the_right_facturen(): void
    {
        $this->getJson('/api/invoices')->assertUnauthorized();
        $this->postJson('/api/invoices', $this->draft())->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/invoices', $this->draft())->assertCreated());

        // Installateur has no facturen.
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/invoices')->assertForbidden();
        $this->getJson('/api/invoices/'.$id)->assertForbidden();
        $this->getJson('/api/invoices/'.$id.'/pdf')->assertForbidden();
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertForbidden();
        $this->getJson('/api/invoices/settings')->assertForbidden();
        $this->getJson('/api/invoices/export')->assertForbidden();
        $this->getJson('/api/invoices/articles?q=KBI')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/invoices/articles?q=KBI')->assertOk()->assertJsonPath('data', []);
    }

    public function test_article_search_gives_own_articles_without_cost_price_and_never_those_of_another_organisation(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $own = $this->article('UD.KBI.20.12');
        $foreign = $this->article('UD.KBI.25.12');
        DB::table('articles')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $response = $this->getJson('/api/invoices/articles?q=KBI')->assertOk();
        $response->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id)->assertJsonPath('data.0.unit_price_cents', 250);
        $this->assertStringNotContainsString('cost', (string) $response->getContent());
    }

    public function test_unknown_or_foreign_invoice_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $foreign = $this->id($this->postJson('/api/invoices', $this->draft())->assertCreated());
        DB::table('invoices')->where('id', $foreign)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        foreach ([(string) Str::uuid(), $foreign] as $id) {
            $this->getJson('/api/invoices/'.$id)->assertNotFound();
            $this->putJson('/api/invoices/'.$id, $this->draft())->assertNotFound();
            $this->deleteJson('/api/invoices/'.$id)->assertNotFound();
            $this->postJson('/api/invoices/'.$id.'/finalize')->assertNotFound();
            $this->postJson('/api/invoices/'.$id.'/credit')->assertNotFound();
            $this->postJson('/api/invoices/'.$id.'/paid', ['paid' => true])->assertNotFound();
            $this->getJson('/api/invoices/'.$id.'/pdf')->assertNotFound();
            $this->getJson('/api/invoices/'.$id.'/mail')->assertNotFound();
            $this->postJson('/api/invoices/'.$id.'/send', ['to' => 'a@example.com'])->assertNotFound();
        }
        $this->getJson('/api/invoices')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/invoices/customer-profile/'.(string) Str::uuid())->assertNotFound();
    }

    public function test_wrong_input_gives_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/invoices', [...$this->draft(), 'lines' => [['description' => 'X', 'quantity' => '1,234', 'unit_price_cents' => 100, 'vat_rate' => 21]]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->postJson('/api/invoices', [...$this->draft(), 'lines' => [['description' => 'X', 'quantity' => '1', 'unit_price_cents' => 100, 'vat_rate' => 6]]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.vat_rate');
        $this->postJson('/api/invoices', [...$this->draft(), 'customer_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->postJson('/api/invoices', [...$this->draft(), 'vat_reverse_charge' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('vat_reverse_charge');
        $this->getJson('/api/invoices?status=raar')->assertUnprocessable();
    }

    public function test_draft_totals_come_from_the_server(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/invoices', [
            ...$this->draft(),
            'discount_type' => 'pct',
            'discount_bp' => 1000,
            'lines' => [
                ['description' => 'Sproeier', 'quantity' => '3', 'unit_price_cents' => 1250, 'vat_rate' => 21],
                ['description' => 'Plantenvoeding', 'quantity' => '1,5', 'unit_price_cents' => 1000, 'vat_rate' => 9],
                ['description' => 'Aanleg', 'quantity' => '2', 'unit_price_cents' => 4500, 'vat_rate' => 21, 'revenue_group' => 'arbeid'],
            ],
        ])->assertCreated();

        // 3750 + 1500 + 9000 = 14250; 10% discount = 1425; excl 12825.
        $response->assertJsonPath('status', 'concept')->assertJsonPath('number', null)
            ->assertJsonPath('subtotal_cents', 14250)->assertJsonPath('discount_total_cents', 1425)
            ->assertJsonPath('excl_cents', 12825)->assertJsonPath('lines.1.quantity', '1.5')
            ->assertJsonPath('lines.1.amount_cents', 1500);
        // 21% over 11475 (3375 + 8100) = 2410; 9% over 1350 = 122.
        $response->assertJsonPath('vat_cents', 2410 + 122)->assertJsonPath('total_cents', 12825 + 2410 + 122);

        $this->postJson('/api/invoices/preview', $this->draft())->assertOk()->assertJsonPath('total_cents', 12100);
    }

    public function test_numbers_are_gapless_per_year_and_a_final_invoice_is_locked(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $first = $this->id($this->postJson('/api/invoices', [...$this->draft(), 'invoice_date' => '2026-03-01']));
        $deleted = $this->id($this->postJson('/api/invoices', [...$this->draft(), 'invoice_date' => '2026-03-02']));
        $second = $this->id($this->postJson('/api/invoices', [...$this->draft(), 'invoice_date' => '2026-03-03']));
        $nextYear = $this->id($this->postJson('/api/invoices', [...$this->draft(), 'invoice_date' => '2027-01-02']));
        // A draft has no number, so deleting one leaves no gap.
        $this->deleteJson('/api/invoices/'.$deleted)->assertNoContent();

        $this->postJson('/api/invoices/'.$second.'/finalize')->assertOk()->assertJsonPath('number', 'F2026-0001')->assertJsonPath('status', 'definitief');
        $this->postJson('/api/invoices/'.$first.'/finalize')->assertOk()->assertJsonPath('number', 'F2026-0002');
        $this->postJson('/api/invoices/'.$nextYear.'/finalize')->assertOk()->assertJsonPath('number', 'F2027-0001');

        $this->postJson('/api/invoices/'.$first.'/finalize')->assertStatus(409);
        $this->putJson('/api/invoices/'.$first, $this->draft())->assertStatus(409)->assertJsonPath('code', 'locked');
        $this->deleteJson('/api/invoices/'.$first)->assertStatus(409);

        // A debtor is made when the invoice becomes final.
        $this->assertSame(1, Debtor::query()->count());
        $this->assertNotNull(Invoice::query()->findOrFail($first)->debtor_id);
    }

    public function test_finalize_needs_a_customer_name_and_lines(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $empty = $this->id($this->postJson('/api/invoices', [...$this->draft(), 'lines' => []]));
        $this->postJson('/api/invoices/'.$empty.'/finalize')->assertUnprocessable()->assertJsonValidationErrors('lines');
        $nameless = $this->id($this->postJson('/api/invoices', [...$this->draft(), 'customer' => ['name' => '']]));
        $this->postJson('/api/invoices/'.$nameless.'/finalize')->assertUnprocessable()->assertJsonValidationErrors('customer.name');
    }

    public function test_customer_fills_the_invoice_and_reverse_charge_needs_a_valid_foreign_vat_number(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = new Customer;
        $customer->forceFill(['name' => 'Tuin GmbH', 'email' => 'tuin@example.com', 'vat_number' => 'DE123456789', 'vat_status' => 'geldig', 'payment_days' => 30])->save();

        $this->getJson('/api/invoices/customer-profile/'.$customer->id)->assertOk()
            ->assertJsonPath('reverse_charge_allowed', true)->assertJsonPath('payment_days', 30);

        $response = $this->postJson('/api/invoices', [...$this->draft(), 'customer_id' => $customer->id, 'invoice_date' => '2026-05-01', 'vat_reverse_charge' => true])
            ->assertCreated();
        $response->assertJsonPath('vat_cents', 0)->assertJsonPath('total_cents', 10000)
            ->assertJsonPath('lines.0.vat_rate', 0)->assertJsonPath('due_date', '2026-05-31')
            ->assertJsonPath('customer.vat_number', 'DE123456789');

        $customer->forceFill(['vat_status' => 'onbereikbaar'])->save();
        $this->postJson('/api/invoices', [...$this->draft(), 'customer_id' => $customer->id, 'vat_reverse_charge' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('vat_reverse_charge');
    }

    public function test_credit_note_never_goes_above_the_invoice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/invoices', $this->draft()));
        $this->postJson('/api/invoices/'.$id.'/credit')->assertStatus(409);
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();

        $credit = $this->postJson('/api/invoices/'.$id.'/credit')->assertCreated()
            ->assertJsonPath('kind', 'credit')->assertJsonPath('total_cents', -12100)->assertJsonPath('lines.0.quantity', '-1');
        $creditId = $this->id($credit);
        // Asking again gives the same open draft.
        $this->postJson('/api/invoices/'.$id.'/credit')->assertCreated()->assertJsonPath('id', $creditId);

        // More than invoiced is refused at finalize.
        $this->putJson('/api/invoices/'.$creditId, [...$this->draft(), 'lines' => [['description' => 'Sproeier', 'quantity' => '-2', 'unit_price_cents' => 10000, 'vat_rate' => 21]]])->assertOk();
        $this->postJson('/api/invoices/'.$creditId.'/finalize')->assertStatus(409)->assertJsonPath('code', 'credit_too_much');

        $this->putJson('/api/invoices/'.$creditId, [...$this->draft(), 'lines' => [['description' => 'Sproeier', 'quantity' => '-1', 'unit_price_cents' => 10000, 'vat_rate' => 21]]])->assertOk();
        $this->postJson('/api/invoices/'.$creditId.'/finalize')->assertOk()->assertJsonPath('number', 'F'.date('Y').'-0002');

        $this->getJson('/api/invoices/'.$id)->assertJsonPath('credits.0.status', 'definitief');
        $this->assertNotNull(Invoice::query()->findOrFail($id)->credited_at);
        $this->postJson('/api/invoices/'.$id.'/credit')->assertStatus(409);
    }

    public function test_paid_and_open_again(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/invoices', $this->draft()));
        $this->postJson('/api/invoices/'.$id.'/paid', ['paid' => true])->assertStatus(409);
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();

        $this->postJson('/api/invoices/'.$id.'/paid', ['paid' => true, 'date' => '2026-02-03'])->assertOk()->assertJsonPath('status', 'betaald');
        $this->getJson('/api/invoices?status=betaald')->assertJsonPath('total', 1);
        $this->postJson('/api/invoices/'.$id.'/paid', ['paid' => false])->assertOk()->assertJsonPath('status', 'definitief')->assertJsonPath('paid_at', null);
        $this->getJson('/api/invoices?status=open')->assertJsonPath('total', 1)->assertJsonPath('open_cents', 12100);
    }

    public function test_list_has_stats_and_per_row_send_and_visma_state(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $finalId = $this->id($this->postJson('/api/invoices', $this->draft()));
        $this->postJson('/api/invoices/'.$finalId.'/finalize')->assertOk();
        $this->postJson('/api/invoices', $this->draft())->assertCreated();

        $response = $this->getJson('/api/invoices')->assertOk()
            ->assertJsonPath('stats.open_cents', 12100)->assertJsonPath('stats.open_count', 1)
            ->assertJsonPath('stats.overdue_count', 0)->assertJsonPath('stats.draft_count', 1)
            ->assertJsonPath('stats.month_excl_cents', 10000);
        $rows = $response->json('data');
        $this->assertIsArray($rows);
        $row = array_values(array_filter($rows, static fn (mixed $candidate): bool => is_array($candidate) && $candidate['id'] === $finalId))[0];
        $this->assertNull($row['reminder']);
        $this->assertNull($row['visma']);
        $this->assertNull($row['send_error']);

        // Filtering the list does not change the figures above it.
        $this->getJson('/api/invoices?status=concept')->assertJsonPath('stats.open_count', 1);
    }

    public function test_the_list_sorts_on_a_chosen_column_with_drafts_last_and_refuses_an_unknown_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $finalId = $this->id($this->postJson('/api/invoices', $this->draft()));
        $this->postJson('/api/invoices/'.$finalId.'/finalize')->assertOk();
        $draftId = $this->id($this->postJson('/api/invoices', $this->draft())->assertCreated());

        foreach (['asc', 'desc'] as $direction) {
            $this->getJson('/api/invoices?sort=number&dir='.$direction)->assertOk()
                ->assertJsonPath('data.0.id', $finalId)->assertJsonPath('data.1.id', $draftId);
        }
        // The number counts per year: an invoice of last year comes before one of this year, whatever its sequence.
        $older = $this->id($this->postJson('/api/invoices', $this->draft()));
        $this->postJson('/api/invoices/'.$older.'/finalize')->assertOk();
        DB::table('invoices')->where('id', $older)->update(['number_year' => 2020, 'number_sequence' => 900]);
        $this->getJson('/api/invoices?sort=number&dir=asc')->assertOk()->assertJsonPath('data.0.id', $older)->assertJsonPath('data.1.id', $finalId);
        $this->getJson('/api/invoices?sort=number&dir=desc')->assertOk()->assertJsonPath('data.0.id', $finalId)->assertJsonPath('data.1.id', $older);
        $this->getJson('/api/invoices?sort=password')->assertUnprocessable();
    }

    public function test_finalize_books_stock_for_a_loose_sale_and_the_credit_books_it_back(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('KBI.20.12');
        $this->receive($article, '10');

        $id = $this->id($this->postJson('/api/invoices', [...$this->draft(), 'lines' => [
            ['article_id' => $article->id, 'code' => 'KBI.20.12', 'description' => 'Koppeling', 'quantity' => '3', 'unit_price_cents' => 250, 'vat_rate' => 21],
        ]]));
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();
        $this->assertSame(7 * Quantity::SCALE, $this->onHand($article->id));

        $credit = $this->id($this->postJson('/api/invoices/'.$id.'/credit'));
        $this->postJson('/api/invoices/'.$credit.'/finalize')->assertOk();
        $this->assertSame(10 * Quantity::SCALE, $this->onHand($article->id));
    }

    public function test_send_without_mail_server_is_refused_and_changes_nothing(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => '', 'services.microsoft_graph.client_id' => '', 'services.microsoft_graph.client_secret' => '']);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/invoices', $this->draft()));
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();

        $this->postJson('/api/invoices/'.$id.'/send', ['to' => 'klant@example.com'])
            ->assertStatus(409)->assertJsonPath('code', 'mail_not_configured');
        Mail::assertNothingQueued();
        $this->getJson('/api/invoices/'.$id)->assertOk()->assertJsonPath('sent_to', null);
    }

    public function test_pdf_mail_and_send(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/invoices', $this->draft()));

        $pdf = $this->get('/api/invoices/'.$id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', (string) $pdf->getContent());

        $this->postJson('/api/invoices/'.$id.'/send', ['to' => 'klant@example.com'])->assertStatus(409);
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();
        $this->getJson('/api/invoices/'.$id.'/mail')->assertOk()->assertJsonPath('to', 'klant@example.com');
        $this->postJson('/api/invoices/'.$id.'/send', ['to' => 'geen-adres'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->postJson('/api/invoices/'.$id.'/send', ['to' => 'klant@example.com', 'subject' => "Factuur\nBcc: x@example.com"])->assertUnprocessable();
        $this->postJson('/api/invoices/'.$id.'/send', ['to' => 'klant@example.com'])->assertOk()->assertJsonPath('sent_to', 'klant@example.com');

        Mail::assertQueued(InvoiceMail::class, 1);
    }

    public function test_the_pdf_header_shows_the_debtor_number_the_work_order_and_the_default_website(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $workOrder = $this->id($this->postJson('/api/workorders', ['title' => 'Reparatie']));
        $workOrderNumber = DB::table('work_orders')->where('id', $workOrder)->value('number');
        $id = $this->id($this->postJson('/api/invoices', $this->draft()));
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();
        $debtorNumber = Debtor::query()->firstOrFail()->number;
        DB::table('invoices')->where('id', $id)->update(['work_order_id' => $workOrder]);

        $text = PdfText::of((string) $this->get('/api/invoices/'.$id.'/pdf')->assertOk()->getContent());

        $this->assertStringContainsString('Debiteurnummer', $text);
        $this->assertStringContainsString((string) $debtorNumber, $text);
        $this->assertStringContainsString('Werkorder', $text);
        $this->assertStringContainsString((string) (is_scalar($workOrderNumber) ? $workOrderNumber : ''), $text);
        $this->assertStringContainsString('aquatechservice.nl', $text);
    }

    public function test_export_is_an_excel_file_and_mark_exported(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/invoices', [...$this->draft(), 'invoice_date' => '2026-04-01']));
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();

        $export = $this->get('/api/invoices/export?from=2026-04-01&to=2026-04-30')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $export->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', (string) $export->getContent());
        // The four sheets of the old export: revenue lines, invoices, totals per category, debtors.
        $workbook = (string) (new ZipReader((string) $export->getContent()))->read('xl/workbook.xml');
        foreach (['Omzetregels', 'Facturen', 'Totalen per categorie', 'Debiteuren'] as $sheet) {
            $this->assertStringContainsString('name="'.$sheet.'"', $workbook);
        }

        $this->postJson('/api/invoices/export/mark', ['from' => '2026-04-01', 'to' => '2026-04-30'])->assertUnprocessable()->assertJsonValidationErrors('exported_at');
        $this->postJson('/api/invoices/export/mark', ['from' => '2026-04-01', 'to' => '2026-04-30', 'exported_at' => $export->headers->get('X-Exported-At')])->assertOk();
        $this->assertNotNull(Invoice::query()->findOrFail($id)->exported_at);
    }

    public function test_settings_change_the_prefix_and_the_payment_days(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $response = $this->getJson('/api/invoices/settings')->assertOk();
        $settings = $response->json('settings');
        $profile = $response->json('profile');
        $this->assertIsArray($settings);
        $this->assertIsArray($profile);

        $this->putJson('/api/invoices/settings', [
            'settings' => [...$settings, 'prefix' => 'AT', 'payment_days' => 7],
            'profile' => [...$profile, 'company_name' => 'AquaTech Service', 'iban' => 'NL00BANK0123456789'],
        ])->assertOk()->assertJsonPath('settings.prefix', 'AT');
        $this->putJson('/api/invoices/settings', ['settings' => [...$settings, 'prefix' => 'A B'], 'profile' => $profile])
            ->assertUnprocessable()->assertJsonValidationErrors('settings.prefix');
        $this->putJson('/api/invoices/settings', ['settings' => [...$settings, 'debtor_start' => 0], 'profile' => $profile])
            ->assertUnprocessable()->assertJsonValidationErrors('settings.debtor_start');
        $this->putJson('/api/invoices/settings', ['settings' => [...$settings, 'debtor_start' => 5000, 'draft_on_done' => false, 'web_credit_on_approval' => true], 'profile' => $profile])
            ->assertOk()->assertJsonPath('settings.debtor_start', 5000)->assertJsonPath('settings.draft_on_done', false)->assertJsonPath('settings.web_credit_on_approval', true);
        $this->putJson('/api/invoices/settings', ['settings' => [...$settings, 'prefix' => 'AT', 'payment_days' => 7], 'profile' => $profile])->assertOk();

        $id = $this->id($this->postJson('/api/invoices', [...$this->draft(), 'invoice_date' => '2026-06-01'])->assertJsonPath('due_date', '2026-06-08'));
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertJsonPath('number', 'AT2026-0001');
    }

    public function test_module_off_blocks_writing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['facturen' => false]);

        $this->postJson('/api/invoices', $this->draft())->assertStatus(409)->assertJsonPath('code', 'module_off');
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(): array
    {
        return [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Dorpsstraat 1\n8071 AA Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
        ];
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function id(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }

    private function onHand(string $articleId): int
    {
        $onHand = StockLevel::query()->where('article_id', $articleId)->value('on_hand');

        return Quantity::parse(is_scalar($onHand) ? (string) $onHand : '0');
    }
}
