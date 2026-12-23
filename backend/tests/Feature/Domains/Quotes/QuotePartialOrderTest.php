<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Invoices\Invoice;
use App\Domains\Orderpick\OrderShipped;
use App\Domains\Quotes\Instalments\PaymentSchedules;
use App\Domains\Quotes\Instalments\QuoteInstalment;
use App\Domains\Quotes\Quote;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Domains\Webshop\Orders\OrderConfirmationPdf;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * Melding: TAK-0144. An accepted quote converts in parts (the remainder stays open, the labour goes to the work
 * order), the deposit is deducted exactly once over the order and quote invoices, the confirmation carries the PDF
 * and the quote number, and every document links to the others.
 */
final class QuotePartialOrderTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        $settings = app(Settings::class);
        $settings->set('quoteProfile', ['companyName' => 'AquaTech', 'email' => 'info@aquatech.test']);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
    }

    public function test_a_quote_converts_in_parts_and_never_twice(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $id = $this->accepted($this->draft());
        [$pipe, $sprinkler, $labour] = $this->lineIds($id);

        // 12 of the 40 sprinklers, no mail.
        $first = $this->postJson('/api/quotes/'.$id.'/order', ['lines' => [['line_id' => $sprinkler, 'quantity_hundredths' => 1200]], 'mail' => false])
            ->assertCreated()->assertJsonPath('order.total_incl_cents', 3630)->json('order.id');
        $this->assertIsString($first);
        $line = DB::table('web_order_lines')->where('web_order_id', $first)->first(['qty', 'quote_line_id', 'quote_hundredths', 'line_excl_cents']);
        $this->assertNotNull($line);
        $this->assertSame(12, $line->qty);
        $this->assertSame($sprinkler, $line->quote_line_id);
        $this->assertSame(1200, $line->quote_hundredths);
        $this->assertSame(3000, $line->line_excl_cents);
        Mail::assertNotQueued(OrderConfirmationMail::class);

        $this->getJson('/api/quotes/'.$id.'/order')->assertOk()
            ->assertJsonPath('order.id', $first)
            ->assertJsonPath('open.discounted', false)
            ->assertJsonPath('open.lines.1.converted_hundredths', 1200)
            ->assertJsonPath('open.lines.1.open_hundredths', 2800)
            ->assertJsonPath('open.lines.2.to_order', false);

        // More than open, half units, a labour line or nothing chosen: refused, nothing made.
        $refuse = fn (array $lines, string $code) => $this->postJson('/api/quotes/'.$id.'/order', ['lines' => $lines])->assertConflict()->assertJsonPath('code', $code);
        $refuse([['line_id' => $sprinkler, 'quantity_hundredths' => 2900]], 'too_much');
        $refuse([['line_id' => $sprinkler, 'quantity_hundredths' => 150]], 'whole_units');
        $refuse([['line_id' => $labour, 'quantity_hundredths' => 100]], 'unknown_line');
        $refuse([['line_id' => $sprinkler, 'quantity_hundredths' => 0]], 'nothing_chosen');
        $this->postJson('/api/quotes/'.$id.'/order', ['lines' => [['line_id' => 'geen-uuid', 'quantity_hundredths' => 100]]])->assertUnprocessable();
        $this->assertSame(1, WebOrder::query()->where('quote_id', $id)->count());

        DB::table('quotes')->where('id', $id)->update(['kind' => 'installatie']);
        // The rest in one go; the labour now goes to a work order (without material) and the customer gets the mail.
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => true]])->assertOk();
        $second = $this->postJson('/api/quotes/'.$id.'/order')->assertCreated()->assertJsonPath('order.total_incl_cents', 13310)->json('order.id');
        $this->assertIsString($second);
        $this->postJson('/api/quotes/'.$id.'/order')->assertConflict()->assertJsonPath('code', 'nothing_left');
        $this->assertSame(14000, (int) DB::table('web_order_lines')->whereIn('web_order_id', [$first, $second])->sum('line_excl_cents'));
        $this->assertSame(4, DB::table('web_order_lines')->where('web_order_id', $second)->where('quote_line_id', $pipe)->value('qty'));

        $workOrder = DB::table('work_orders')->where('quote_id', $id)->first(['data']);
        $this->assertNotNull($workOrder);
        $data = json_decode(is_string($workOrder->data) ? $workOrder->data : '', true);
        $this->assertIsArray($data);
        $this->assertSame([], $data['materials'] ?? []);
        $this->assertNotSame([], $data['steps'] ?? []);
        // The labour work order does not block a later conversion of the quote either.
        $this->postJson('/api/quotes/'.$id.'/order')->assertConflict()->assertJsonPath('code', 'nothing_left');

        $quoteNumber = DB::table('quotes')->where('id', $id)->value('number');
        $this->assertIsString($quoteNumber);
        Mail::assertQueued(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->hasTo('klant@example.com')
            && $mail->pdfOrderId === $second && $mail->depositInvoiceIds === [] && in_array('Uw offerte: '.$quoteNumber, $mail->paragraphs, true));
        $this->assertStringStartsWith('%PDF', app(OrderConfirmationPdf::class)->render(WebOrder::query()->findOrFail($second)));

        $this->getJson('/api/quotes/'.$id.'/order')->assertOk()->assertJsonCount(2, 'orders')
            ->assertJsonPath('open.lines.0.open_hundredths', 0)->assertJsonPath('open.lines.1.open_hundredths', 0);

        // The final invoice of the quote only holds the labour: the orders invoice the material.
        $invoiceId = $this->postJson('/api/quotes/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoiceId);
        $this->getJson('/api/invoices/'.$invoiceId)->assertOk()->assertJsonPath('total_cents', 106480);
    }

    public function test_the_deposit_is_deducted_once_over_the_order_and_quote_invoices(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $id = $this->accepted([...$this->draft(), 'deposit' => ['on' => true, 'type' => 'amount', 'bp' => 0, 'cents' => 5000]]);
        $deposit = Invoice::query()->where('quote_id', $id)->whereNotNull('deposit')->firstOrFail();
        $this->assertSame(5000, $deposit->total_cents);
        [, $sprinkler] = $this->lineIds($id);

        // First order (36,30) is smaller than the deposit: invoiced at zero, the rest of the deposit stays open. Its
        // confirmation carries the deposit invoice; a later order of the quote does not send it again.
        $first = $this->postJson('/api/quotes/'.$id.'/order', ['lines' => [['line_id' => $sprinkler, 'quantity_hundredths' => 1200]]])->assertCreated()->json('order.id');
        $this->assertIsString($first);
        $firstInvoice = $this->ship($first);
        $this->assertSame(0, $firstInvoice->total_cents);
        $this->assertSame(1, $firstInvoice->lines()->where('is_deposit', true)->count());

        // Second order: the rest of the deposit (36,30 of the 50,00 went first).
        $second = $this->postJson('/api/quotes/'.$id.'/order')->assertCreated()->json('order.id');
        $this->assertIsString($second);
        Mail::assertQueued(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->pdfOrderId === $first && $mail->depositInvoiceIds === [$deposit->id]);
        Mail::assertQueued(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->pdfOrderId === $second && $mail->depositInvoiceIds === []);
        $secondInvoice = $this->ship($second);
        $this->assertSame(1, $secondInvoice->lines()->where('is_deposit', true)->count());
        $this->assertSame(WebOrder::query()->findOrFail($second)->total_incl_cents - 1370, $secondInvoice->total_cents);

        // The final invoice of the quote: the labour, nothing of the deposit left to deduct.
        $invoiceId = $this->postJson('/api/quotes/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoiceId);
        $final = Invoice::query()->findOrFail($invoiceId);
        $this->assertSame(106480, $final->total_cents);
        $this->assertSame(0, $final->lines()->where('is_deposit', true)->count());

        // Deducted together: exactly the deposit (50,00 incl.), never more.
        $deducted = 0;
        foreach (Invoice::query()->where('kind', Invoice::INVOICE)->whereNull('deposit')->get(['id', 'prices_incl']) as $invoice) {
            foreach ($invoice->lines()->where('is_deposit', true)->get(['amount_cents', 'vat_rate']) as $line) {
                $deducted -= $invoice->prices_incl ? $line->amount_cents : (int) round($line->amount_cents * 1.21);
            }
        }
        $this->assertSame(5000, $deducted);
    }

    public function test_a_draft_instalment_is_not_sent_on_top_of_an_order_that_was_invoiced_in_full(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'aanbetaling-automatisch' => false]])->assertOk();
        $row = static fn (int $percentage, string $moment): array => ['pct_bp' => $percentage, 'moment' => $moment, 'due_on' => null, 'description' => null, 'events' => []];
        $id = $this->accepted([...$this->draft(), 'payment_plan' => ['schedule' => null, 'method' => 'overschrijving', 'rows' => [$row(9000, 'akkoord'), $row(1000, 'oplevering')]]]);
        $draft = Invoice::query()->where('quote_id', $id)->whereNotNull('deposit')->sole();
        $this->assertTrue($draft->isDraft());

        // The order ships first and deducts nothing, because that invoice was no invoice yet.
        $order = $this->postJson('/api/quotes/'.$id.'/order', ['mail' => false])->assertCreated()->json('order.id');
        $this->assertIsString($order);
        $this->assertSame(WebOrder::query()->findOrFail($order)->total_incl_cents, $this->ship($order)->total_cents);
        $this->postJson('/api/invoices/'.$draft->id.'/finalize')->assertConflict()->assertJsonPath('code', 'instalment_too_much');
        $this->assertTrue($draft->refresh()->isDraft());
        $this->deleteJson('/api/invoices/'.$draft->id)->assertSuccessful();
    }

    public function test_an_instalment_never_asks_a_vat_rate_that_the_order_bills_completely(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'aanbetaling-automatisch' => false]])->assertOk();
        $row = static fn (int $percentage, string $moment): array => ['pct_bp' => $percentage, 'moment' => $moment, 'due_on' => null, 'description' => null, 'events' => []];
        $draft = $this->draft();
        $lines = $draft['lines'];
        $this->assertIsArray($lines);
        // The material at 9%, the labour at 21%.
        $draft['lines'] = array_map(static fn (mixed $line): array => [...(array) $line, 'vat_rate' => is_array($line) && $line['section'] === 'arbeid' ? 21 : 9], $lines);
        $draft['payment_plan'] = ['schedule' => null, 'method' => 'overschrijving', 'rows' => [$row(1000, 'akkoord'), $row(2000, 'keuring'), $row(7000, 'oplevering')]];
        app(PaymentSchedules::class)->save([...app(PaymentSchedules::class)->get(), 'moments' => [['key' => 'keuring', 'name' => 'Na keuring']]]);
        $id = $this->accepted($draft);
        $first = Invoice::query()->where('quote_id', $id)->sole();
        $order = $this->postJson('/api/quotes/'.$id.'/order', ['mail' => false])->assertCreated()->json('order.id');
        $this->assertIsString($order);

        // Paid up front and not invoiced yet: the 9% is asked completely, so the next instalment is 21% only.
        WebOrder::query()->whereKey($order)->update(['payment_method' => WebOrder::ONLINE]);
        $second = $this->postJson('/api/quotes/'.$id.'/instalments/'.QuoteInstalment::ofQuote($id)[1]->id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($second);
        $this->assertSame([21], array_column(Invoice::query()->findOrFail($second)->vat_breakdown['vat'] ?? [], 'rate'));
        $this->deleteJson('/api/invoices/'.$second)->assertSuccessful();

        // Invoiced in full while the first instalment is a draft: together below the quote, but its 9% would never come off.
        WebOrder::query()->whereKey($order)->update(['payment_method' => WebOrder::ON_ACCOUNT]);
        $this->ship($order);
        $this->postJson('/api/invoices/'.$first->id.'/finalize')->assertConflict()->assertJsonPath('code', 'instalment_too_much');
        $this->deleteJson('/api/invoices/'.$first->id)->assertSuccessful();
        $this->postJson('/api/quotes/'.$id.'/invoice')->assertCreated();
        $this->assertSame(Quote::query()->findOrFail($id)->total_cents, (int) Invoice::query()->where('quote_id', $id)->orWhere('web_order_id', $order)->sum('total_cents'));
    }

    public function test_a_quote_with_a_discount_converts_only_as_a_whole(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $id = $this->accepted([...$this->draft(), 'discount_type' => 'pct', 'discount_bp' => 1000]);
        [, $sprinkler] = $this->lineIds($id);
        $this->getJson('/api/quotes/'.$id.'/order')->assertOk()->assertJsonPath('open.discounted', true);

        $this->postJson('/api/quotes/'.$id.'/order', ['lines' => [['line_id' => $sprinkler, 'quantity_hundredths' => 1200]]])->assertConflict()->assertJsonPath('code', 'discount_whole');
        $this->assertSame(0, WebOrder::query()->where('quote_id', $id)->count());
        $this->postJson('/api/quotes/'.$id.'/order', ['mail' => false])->assertCreated();
        $this->postJson('/api/quotes/'.$id.'/order')->assertConflict()->assertJsonPath('code', 'already_converted');
    }

    public function test_the_document_chain_links_quote_order_and_invoices_by_right(): void
    {
        Mail::fake();
        $this->getJson('/api/document-chain?kind=quote&id='.Str::uuid()->toString())->assertUnauthorized();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $id = $this->accepted([...$this->draft(), 'deposit' => ['on' => true, 'type' => 'amount', 'bp' => 0, 'cents' => 5000]]);
        $order = $this->postJson('/api/quotes/'.$id.'/order', ['mail' => false])->assertCreated()->json('order.id');
        $this->assertIsString($order);

        $fromQuote = $this->getJson('/api/document-chain?kind=quote&id='.$id)->assertOk()->json('items');
        $this->assertIsArray($fromQuote);
        $this->assertSame(['quote', 'order', 'invoice'], array_column($fromQuote, 'kind'));
        $this->assertSame(['Offerte', 'Verkooporder', 'Aanbetalingsfactuur'], array_column($fromQuote, 'label'));
        // The same chain from the order.
        $this->assertSame($fromQuote, $this->getJson('/api/document-chain?kind=order&id='.$order)->assertOk()->json('items'));

        $this->getJson('/api/document-chain?kind=iets&id='.$id)->assertUnprocessable();
        $this->getJson('/api/document-chain?kind=quote&id=geen-uuid')->assertUnprocessable();
        $this->getJson('/api/document-chain?kind=order&id='.Str::uuid()->toString())->assertNotFound();

        // Someone with only offertes sees the quote but not the order (beheer) or the invoices (facturen); a picker may not ask.
        $this->actingAs(User::factory()->withRights('offertes.inzien', 'offertes.alle')->create());
        $this->assertSame(['quote'], array_column((array) $this->getJson('/api/document-chain?kind=quote&id='.$id)->assertOk()->json('items'), 'kind'));
        $this->getJson('/api/document-chain?kind=order&id='.$order)->assertForbidden();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/document-chain?kind=quote&id='.$id)->assertForbidden();

        // Another organisation: 404.
        $this->actingAs($admin);
        DB::table('quotes')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        DB::table('web_orders')->where('id', $order)->update(['tenant_id' => Tenant::query()->create(['name' => 'Nog een organisatie'])->id]);
        $this->getJson('/api/document-chain?kind=quote&id='.$id)->assertNotFound();
        $this->getJson('/api/document-chain?kind=order&id='.$order)->assertNotFound();
    }

    /**
     * Ships an order on account as a whole and returns its invoice.
     */
    private function ship(string $orderId): Invoice
    {
        WebOrder::query()->findOrFail($orderId)->forceFill(['status' => WebOrder::SHIPPED])->save();
        OrderShipped::dispatch($orderId);

        return Invoice::query()->where('web_order_id', $orderId)->where('kind', Invoice::INVOICE)->firstOrFail();
    }

    /**
     * Makes and accepts a quote and returns its id.
     *
     * @param  array<string, mixed>  $draft
     */
    private function accepted(array $draft): string
    {
        $id = $this->postJson('/api/quotes', $draft)->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        // Labour next to an order: a quote from before the kinds (ADR 0172), later marked Installatie by the migration.
        DB::table('quotes')->where('id', $id)->update(['kind' => 'handel']);

        return $id;
    }

    /**
     * The ids of the pipe, sprinkler and labour line, from the conversion screen.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function lineIds(string $quoteId): array
    {
        $lines = $this->getJson('/api/quotes/'.$quoteId.'/order')->assertOk()->json('open.lines');
        $this->assertIsArray($lines);
        $ids = array_column($lines, 'id', 'description');
        $pipe = $ids['PE-buis'] ?? null;
        $sprinkler = $ids['Sproeier'] ?? null;
        $labour = $ids['Aanleg'] ?? null;
        $this->assertIsString($pipe);
        $this->assertIsString($sprinkler);
        $this->assertIsString($labour);

        return [$pipe, $sprinkler, $labour];
    }

    /**
     * Quote: 4 pipes of 10,00, 40 sprinklers of 2,50 and 16 hours of 55,00, all 21% VAT (1.234,20 incl.).
     *
     * @return array<string, mixed>
     */
    private function draft(): array
    {
        return [
            'title' => 'Beregening voortuin',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [
                ['description' => 'PE-buis', 'quantity' => '4', 'unit' => 'st', 'unit_price_cents' => 1000, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Sproeier', 'quantity' => '40', 'unit' => 'st', 'unit_price_cents' => 250, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Aanleg', 'quantity' => '16', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
            ],
        ];
    }
}
