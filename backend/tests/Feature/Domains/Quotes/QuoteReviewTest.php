<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceMail;
use App\Domains\Klanten\Customer;
use App\Domains\Planner\Plan;
use App\Domains\Quotes\Installation\InstallationTemplates;
use App\Domains\Quotes\QuoteInvoicer;
use App\Domains\Quotes\QuoteWorkOrderSource;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\ConfiguresMail;
use Tests\Support\FakesPdok;
use Tests\Support\PdfText;
use Tests\TestCase;

/** The findings of the code review on quotes (Melding: TAK-0383). */
final class QuoteReviewTest extends TestCase
{
    use ConfiguresMail;
    use FakesPdok;
    use RefreshDatabase;
    use StockTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        $this->configureMail();
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_a_save_without_the_plan_keeps_the_plan_and_an_explicit_null_takes_it_off(): void
    {
        $plan = new Plan;
        $plan->forceFill(['title' => 'Achtertuin', 'data' => ['zones' => []]])->save();
        $id = $this->id($this->postJson('/api/quotes', [...$this->draft(), 'plan_id' => $plan->id, 'plan_title' => 'Achtertuin'])->assertCreated());

        $this->putJson('/api/quotes/'.$id, $this->draft())->assertOk()->assertJsonPath('plan_id', $plan->id)->assertJsonPath('plan_title', 'Achtertuin');
        $this->putJson('/api/quotes/'.$id, [...$this->draft(), 'plan_id' => null, 'plan_title' => null])->assertOk()->assertJsonPath('plan_id', null)->assertJsonPath('plan_title', null);
    }

    public function test_reverse_charge_keeps_the_real_rate_for_later_and_shows_zero_everywhere(): void
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Tuin GmbH', 'vat_number' => 'DE123456789', 'vat_status' => 'geldig'])->save();
        $draft = [...$this->draft(), 'customer_id' => $customer->id, 'vat_reverse_charge' => true, 'deposit' => ['on' => true, 'type' => 'amount', 'cents' => 5000]];
        $made = $this->postJson('/api/quotes', $draft)->assertCreated()->assertJsonPath('vat_cents', 0)->assertJsonPath('lines.0.vat_rate', 21);
        $id = $this->id($made);

        $this->getJson('/api/public/quote', $this->link($id))->assertOk()->assertJsonPath('lines.0.vat_rate', 0);
        $pdf = PdfText::of((string) $this->get('/api/quotes/'.$id.'/pdf')->assertOk()->getContent());
        $this->assertStringContainsString("\n0%\n", $pdf);
        $this->assertStringNotContainsString('21%', $pdf);

        // The invoice stays without VAT and still deducts the deposit.
        $copy = $this->id($this->postJson('/api/quotes/'.$id.'/copy')->assertCreated());
        $this->accept($copy);
        $invoice = $this->postJson('/api/quotes/'.$copy.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoice);
        $this->getJson('/api/invoices/'.$invoice)->assertOk()->assertJsonPath('vat_cents', 0)->assertJsonPath('total_cents', 10000 - 5000)->assertJsonPath('lines.0.vat_rate', 21);

        // Switched off, the rate is back.
        $this->putJson('/api/quotes/'.$id, [...$this->draft(), 'lines' => [['vat_rate' => $made->json('lines.0.vat_rate')] + $this->draft()['lines'][0]]])->assertOk()->assertJsonPath('vat_cents', 2100);
    }

    public function test_the_final_invoice_waits_for_a_deposit_invoice_that_is_still_a_draft(): void
    {
        app(Settings::class)->set('modules', ['aanbetaling-automatisch' => false]);
        $id = $this->withDeposit();
        $this->accept($id);
        $deposit = $this->postJson('/api/quotes/'.$id.'/deposit-invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($deposit);

        $this->postJson('/api/quotes/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'deposit_draft');
        $this->postJson('/api/invoices/'.$deposit.'/finalize')->assertOk();
        $invoice = $this->postJson('/api/quotes/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoice);
        $this->getJson('/api/invoices/'.$invoice)->assertJsonPath('total_cents', 12100 - 5000);
    }

    public function test_a_second_try_after_acceptance_finishes_the_deposit_invoice_and_sends_it_once(): void
    {
        app(Settings::class)->set('modules', ['aanbetaling-automatisch' => false]);
        $id = $this->withDeposit();
        $this->accept($id);
        // The first try stopped after it made the draft.
        $this->postJson('/api/quotes/'.$id.'/deposit-invoice')->assertCreated();
        app(Settings::class)->set('modules', ['aanbetaling-automatisch' => true]);
        $this->app->forgetInstance(Settings::class);

        app(QuoteInvoicer::class)->afterAccepted($id, null);
        $invoice = Invoice::query()->where('quote_id', $id)->sole();
        $this->assertSame(Invoice::FINAL, $invoice->status);
        $this->assertNotNull($invoice->sent_at);
        app(QuoteInvoicer::class)->afterAccepted($id, null);
        $this->assertSame(1, Invoice::query()->where('quote_id', $id)->count());
        Mail::assertQueuedCount(1);
        Mail::assertQueued(InvoiceMail::class);
    }

    public function test_someone_without_the_amounts_never_wipes_the_prices_of_a_template(): void
    {
        $template = ['id' => 'pomp-plaatsen', 'name' => 'Pomp plaatsen', 'kind' => 'werk', 'unit' => 'stuk', 'unit_amount_cents' => 45000, 'parts' => [
            ['key' => 'machine', 'kind' => 'kosten', 'description' => 'Minikraan', 'quantity' => '1', 'unit_price_cents' => 15000],
        ]];
        $this->putJson('/api/quotes/installation-templates', ['template' => $template])->assertOk();

        $this->actingAs(User::factory()->withRights('instellingen.bewerken', 'offertes.inzien')->withTwoFactor()->create());
        // As the screen sends what it never got.
        $template = [...$template, 'name' => 'Pomp zetten', 'unit_amount_cents' => null];
        $template['parts'][0]['unit_price_cents'] = 0;
        $this->putJson('/api/quotes/installation-templates', ['template' => $template])->assertOk();

        $saved = app(InstallationTemplates::class)->find('pomp-plaatsen');
        $this->assertNotNull($saved);
        $this->assertSame(['Pomp zetten', 45000, 15000], [$saved['name'], $saved['unit_amount_cents'], $saved['parts'][0]['unit_price_cents']]);
    }

    public function test_the_public_preview_hides_the_line_amounts_of_a_quote_with_only_a_total(): void
    {
        $draft = [...$this->draft(), 'layout' => 'totaal'];
        $draft['lines'][] = ['key' => 'optie', 'description' => 'Regensensor', 'quantity' => '1', 'unit_price_cents' => 2000, 'vat_rate' => 21, 'section' => 'materiaal', 'optional' => true];
        $id = $this->id($this->postJson('/api/quotes', $draft)->assertCreated());

        $this->postJson('/api/public/quote/preview', ['options' => ['optie']], $this->link($id))->assertOk()
            ->assertJsonPath('subtotal_cents', 12000)->assertJsonPath('lines.0.amount_cents', null)->assertJsonPath('lines.1.amount_cents', 2000);
    }

    public function test_the_link_of_a_quote_that_went_back_to_concept_does_not_open(): void
    {
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $link = $this->link($id);
        $this->getJson('/api/public/quote', $link)->assertOk();

        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'concept'])->assertOk();
        $this->getJson('/api/public/quote', $link)->assertNotFound();
        $this->get('/api/public/quote/pdf', $link)->assertNotFound();
        $this->postJson('/api/quotes/'.$id.'/share')->assertOk();
        $this->getJson('/api/public/quote', $link)->assertOk();
    }

    public function test_the_pdf_names_the_dutch_day_of_the_acceptance(): void
    {
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        // 00:30 on 2 July in Amsterdam.
        $this->travelTo('2026-07-01T22:30:00Z');
        $this->accept($id);
        $this->travelBack();

        $this->assertStringContainsString('2-7-2026', PdfText::of((string) $this->get('/api/quotes/'.$id.'/pdf')->assertOk()->getContent()));
    }

    public function test_a_deposit_percentage_out_of_range_is_refused_instead_of_changed(): void
    {
        foreach ([0, 50, 9500] as $bp) {
            $this->postJson('/api/quotes', [...$this->draft(), 'deposit' => ['on' => true, 'type' => 'pct', 'bp' => $bp]])->assertUnprocessable()->assertJsonValidationErrors('deposit.bp');
        }
        $this->postJson('/api/quotes', [...$this->draft(), 'deposit' => ['on' => false, 'type' => 'pct', 'bp' => 0]])->assertCreated();
        $this->postJson('/api/quotes', [...$this->draft(), 'deposit' => ['on' => true, 'type' => 'amount', 'bp' => 0, 'cents' => 1000]])->assertCreated()->assertJsonPath('deposit_amount_cents', 1000);
        $this->postJson('/api/quotes', [...$this->draft(), 'deposit' => ['on' => true, 'type' => 'pct', 'bp' => 9000]])->assertCreated()->assertJsonPath('deposit.bp', 9000);
    }

    public function test_an_option_the_customer_chooses_counts_in_the_planned_days_and_changes_no_price(): void
    {
        $post = static fn (int $minutes): array => ['kind' => 'werk', 'expected_minutes_hundredths' => $minutes];
        $line = ['quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'post'];
        // 8 hours, and 32 more as an option.
        $made = $this->postJson('/api/quotes', ['kind' => 'installatie', 'customer' => ['name' => 'Jan Tuin'], 'installation' => ['travel' => ['mode' => 'verdelen', 'km_hundredths' => 5000, 'minutes_hundredths' => 0]], 'lines' => [
            [...$line, 'key' => 'vast', 'description' => 'Aanleg', 'post' => $post(48000)],
            [...$line, 'key' => 'optie', 'description' => 'Extra tuin', 'optional' => true, 'post' => $post(192000)],
        ]])->assertCreated();
        $id = $this->id($made);
        $before = app(QuoteWorkOrderSource::class)->forWorkOrder($id);
        $this->assertNotNull($before);
        $this->assertSame(1, $before['job']['days'] ?? null);
        $prices = DB::table('quote_lines')->where('quote_id', $id)->orderBy('position')->pluck('unit_price_cents')->all();

        $link = $this->link($id);
        $version = $this->getJson('/api/public/quote', $link)->json('version');
        $this->postJson('/api/public/quote/respond', ['answer' => 'akkoord', 'name' => 'Jan Tuin', 'terms' => true, 'signature' => self::signature(), 'options' => ['optie'], 'version' => $version], $link)->assertOk();

        $after = app(QuoteWorkOrderSource::class)->forWorkOrder($id);
        $this->assertNotNull($after);
        $this->assertSame(5, $after['job']['days'] ?? null);
        $this->assertSame($prices, DB::table('quote_lines')->where('quote_id', $id)->orderBy('position')->pluck('unit_price_cents')->all());
        $this->getJson('/api/quotes/'.$id)->assertJsonPath('installation.result.expected_minutes_hundredths', 240000)
            ->assertJsonPath('installation.result.travel', $made->json('installation.result.travel'));
    }

    public function test_a_trade_quote_that_became_an_order_makes_no_empty_invoice(): void
    {
        $this->putJson('/api/admin/modules', ['flags' => ['webshop' => true, 'verkooporder-automatisch' => false]])->assertOk();
        $article = $this->article('SLANG.16');
        $this->receive($article, '10', 100);
        $draft = $this->draft();
        $draft['lines'] = [['article_id' => $article->id, 'code' => 'SLANG.16', 'description' => 'Slang', 'quantity' => '2', 'unit' => 'm', 'unit_price_cents' => 250, 'vat_rate' => 21, 'section' => 'materiaal']];
        $id = $this->id($this->postJson('/api/quotes', [...$draft, 'kind' => 'handel'])->assertCreated());
        $this->accept($id);
        $this->postJson('/api/quotes/'.$id.'/order')->assertCreated();

        $this->postJson('/api/quotes/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'nothing_to_invoice');
        $this->assertSame(0, Invoice::query()->where('quote_id', $id)->count());
    }

    private function withDeposit(): string
    {
        return $this->id($this->postJson('/api/quotes', [...$this->draft(), 'deposit' => ['on' => true, 'type' => 'amount', 'cents' => 5000]])->assertCreated());
    }

    private function accept(string $id): void
    {
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
    }

    /**
     * Shares the quote and gives the header the customer page sends.
     *
     * @return array{X-Offerte-Token: string}
     */
    private function link(string $id): array
    {
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);

        return ['X-Offerte-Token' => substr($url, (int) strpos($url, '#t=') + 3)];
    }

    /**
     * @return array{customer: array<string, string>, lines: list<array<string, mixed>>}
     */
    private function draft(): array
    {
        return [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 10000, 'vat_rate' => 21, 'section' => 'arbeid']],
        ];
    }

    private static function signature(): string
    {
        return 'data:image/png;base64,'.base64_encode("\x89PNG\r\n\x1a\n".str_repeat('x', 200));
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
}
