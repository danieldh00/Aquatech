<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceLifecycle;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\WebReturnCreditor;
use App\Domains\Orderpick\Shipment;
use App\Domains\Orderpick\ShipmentCreated;
use App\Domains\Orderpick\ShipmentLine;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Domains\Webshop\Returns\ReturnStatusMail;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnApproved;
use App\Domains\Webshop\Returns\WebReturnCompleted;
use App\Domains\Webshop\Returns\WebReturnLine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A completed webshop return gets one credit note for the approved pieces; a private customer who sends everything
 * back also gets the shipping back (ADR 0052).
 */
final class WebReturnCreditTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_return_credits_only_the_returned_pieces_once(): void
    {
        [$order, $lines] = $this->paidOrder();
        $return = $this->completedReturn($order, [$lines[0]->id => 1], 'R2026-0001');

        WebReturnCompleted::dispatch($return->id, $order->id);
        WebReturnCompleted::dispatch($return->id, $order->id);

        $credits = Invoice::query()->with('lines')->where('kind', Invoice::CREDIT)->get();
        $this->assertCount(1, $credits);
        $credit = $credits->firstOrFail();
        $this->assertSame(Invoice::FINAL, $credit->status);
        $this->assertSame($return->id, $credit->web_return_id);
        $this->assertSame(-1299, $credit->total_cents);
        $this->assertSame(['Sproeier'], $credit->lines->pluck('description')->all());
        $this->assertSame([-100], $credit->lines->pluck('quantity_hundredths')->all());
        $this->assertStringContainsString('retour R2026-0001', (string) $credit->intro);
    }

    public function test_the_completion_mail_names_the_credit_note_as_in_the_old_shop(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        [$order, $lines] = $this->paidOrder();
        $return = $this->completedReturn($order, [$lines[0]->id => 1], 'R2026-0001');

        WebReturnCompleted::dispatch($return->id, $order->id);

        $credit = Invoice::query()->where('web_return_id', $return->id)->sole();
        $this->assertNotNull($credit->number);
        Mail::assertQueued(ReturnStatusMail::class, fn (ReturnStatusMail $mail): bool => $mail->kind === 'afgerond'
            && in_array('We hebben de artikelen van je retour ontvangen. Je creditnota '.$credit->number.' is aangemaakt en komt apart in je mailbox.', $mail->paragraphs, true));
    }

    public function test_without_a_credit_note_the_completion_mail_still_goes(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'shop@example.nl']);
        [$order, $lines] = $this->paidOrder(invoiced: false);
        $return = $this->completedReturn($order, [$lines[0]->id => 1], 'R2026-0001');

        WebReturnCompleted::dispatch($return->id, $order->id);

        Mail::assertQueued(ReturnStatusMail::class, fn (ReturnStatusMail $mail): bool => $mail->kind === 'afgerond'
            && in_array('We hebben de artikelen van je retour ontvangen. Je ontvangt de creditnota van ons.', $mail->paragraphs, true));
    }

    public function test_private_customer_sending_everything_back_gets_the_shipping_too(): void
    {
        [$order, $lines] = $this->paidOrder();
        $first = $this->completedReturn($order, [$lines[0]->id => 3], 'R2026-0001');
        WebReturnCompleted::dispatch($first->id, $order->id);
        $second = $this->completedReturn($order, [$lines[1]->id => 2], 'R2026-0002');
        WebReturnCompleted::dispatch($second->id, $order->id);

        $firstCredit = Invoice::query()->with('lines')->where('web_return_id', $first->id)->firstOrFail();
        $secondCredit = Invoice::query()->with('lines')->where('web_return_id', $second->id)->firstOrFail();
        $this->assertSame(['Sproeier'], $firstCredit->lines->pluck('description')->all());
        $this->assertSame(['Druppelslang', 'Verzendkosten (DPD)'], $secondCredit->lines->pluck('description')->all());
        $this->assertSame(-$order->total_incl_cents, $firstCredit->total_cents + $secondCredit->total_cents);
    }

    public function test_business_customer_keeps_the_shipping(): void
    {
        [$order, $lines] = $this->paidOrder(group: 'zakelijk');
        $return = $this->completedReturn($order, [$lines[0]->id => 3, $lines[1]->id => 2], 'R2026-0001');

        WebReturnCompleted::dispatch($return->id, $order->id);

        $credit = Invoice::query()->with('lines')->where('web_return_id', $return->id)->firstOrFail();
        $this->assertSame(['Sproeier', 'Druppelslang'], $credit->lines->pluck('description')->all());
    }

    public function test_a_return_over_two_deliveries_credits_both_invoices_and_the_shipping_once(): void
    {
        [$order, $lines] = $this->paidOrder(invoiced: false);
        $order->forceFill(['payment_method' => 'rekening', 'pay_status' => null, 'paid_at' => null])->save();
        foreach ([[1, $lines[0], 3], [2, $lines[1], 2]] as [$number, $line, $qty]) {
            $shipment = new Shipment;
            $shipment->forceFill(['web_order_id' => $order->id, 'number' => $number, 'shipped_by_name' => 'Picker', 'carrier' => 'dpd'])->save();
            $row = new ShipmentLine;
            $row->forceFill(['shipment_id' => $shipment->id, 'web_order_line_id' => $line->id, 'qty' => $qty])->save();
            $this->travel(1)->minutes();
            ShipmentCreated::dispatch($order->id);
        }
        $this->assertSame(2, Invoice::query()->where('kind', Invoice::INVOICE)->count());

        $first = $this->completedReturn($order, [$lines[1]->id => 1], 'R2026-0001');
        WebReturnCompleted::dispatch($first->id, $order->id);
        $this->assertSame(-450, Invoice::query()->where('web_return_id', $first->id)->sole()->total_cents);

        $rest = $this->completedReturn($order, [$lines[0]->id => 3, $lines[1]->id => 1], 'R2026-0002');
        WebReturnCompleted::dispatch($rest->id, $order->id);
        WebReturnCompleted::dispatch($rest->id, $order->id);
        $credits = Invoice::query()->with('lines')->where('web_return_id', $rest->id)->get();
        $this->assertCount(2, $credits);
        $this->assertSame(-(3897 + 450 + 720), $credits->sum('total_cents'));
        $this->assertSame(0, Invoice::query()->where('kind', Invoice::INVOICE)->whereNull('credited_at')->count());
    }

    public function test_a_business_return_of_everything_also_credits_the_settled_deposit(): void
    {
        [$order, $lines] = $this->paidOrder(group: 'zakelijk', invoiced: false);
        $invoice = app(InvoiceBook::class)->create(['customer' => ['name' => 'Jan Tuin'], 'prices_incl' => true, 'lines' => [
            ['code' => 'C0', 'description' => 'Sproeier', 'quantity_hundredths' => 300, 'unit_price_cents' => 1299, 'vat_rate' => 21],
            ['description' => 'Af: aanbetaling', 'quantity_hundredths' => 100, 'unit_price_cents' => -1000, 'vat_rate' => 21, 'revenue_group' => 'overig', 'is_deposit' => true],
        ]], ['source' => 'webshop', 'web_order_id' => $order->id]);
        app(InvoiceLifecycle::class)->finalize($invoice, null);
        $return = $this->completedReturn($order, [$lines[0]->id => 3], 'R2026-0001');
        WebReturnCompleted::dispatch($return->id, $order->id);

        $credit = Invoice::query()->where('web_return_id', $return->id)->sole();
        $this->assertSame([Invoice::FINAL, -2897], [$credit->status, $credit->total_cents]);
    }

    public function test_the_log_names_the_codes_that_could_not_be_credited(): void
    {
        [$order, $lines] = $this->paidOrder();
        // A code of digits only: PHP makes it a number as the key of a list.
        WebOrderLine::query()->whereKey($lines[0]->id)->update(['code' => '10025', 'base_code' => '10025']);
        $return = $this->completedReturn($order, [$lines[0]->id => 1], 'R2026-0001');
        $codes = [];
        Log::listen(static function (MessageLogged $entry) use (&$codes): void {
            if (str_contains($entry->message, 'niet helemaal gecrediteerd')) {
                $codes[] = $entry->context['codes'] ?? null;
            }
        });

        WebReturnCompleted::dispatch($return->id, $order->id);

        $this->assertSame([[10025]], $codes);
    }

    public function test_no_credit_without_final_invoice_or_completed_return(): void
    {
        [$order, $lines] = $this->paidOrder(invoiced: false);
        $return = $this->completedReturn($order, [$lines[0]->id => 1], 'R2026-0001');
        $this->assertNull(app(WebReturnCreditor::class)->credit($return->id));

        [$other, $otherLines] = $this->paidOrder(number: 'W2026-0002');
        $open = $this->completedReturn($other, [$otherLines[0]->id => 1], 'R2026-0002', WebReturn::APPROVED);
        $this->assertNull(app(WebReturnCreditor::class)->credit($open->id));
        $this->assertSame(0, Invoice::query()->where('kind', Invoice::CREDIT)->count());
    }

    public function test_draft_credit_is_finalised_on_a_later_run(): void
    {
        [$order, $lines] = $this->paidOrder();
        $this->saveSettings(['web_orders_finalize' => false]);
        $return = $this->completedReturn($order, [$lines[1]->id => 1], 'R2026-0001');

        $draft = app(WebReturnCreditor::class)->credit($return->id);
        $this->assertNotNull($draft);
        $this->assertSame(Invoice::DRAFT, $draft->status);

        $this->saveSettings(['web_orders_finalize' => true]);
        $final = app(WebReturnCreditor::class)->credit($return->id);
        $this->assertNotNull($final);
        $this->assertSame($draft->id, $final->id);
        $this->assertSame(Invoice::FINAL, $final->status);
        $this->assertNotNull($final->number);
    }

    public function test_credit_on_approval_is_made_at_approval_only_with_the_setting_and_found_again_at_completion(): void
    {
        [$order, $lines] = $this->paidOrder();
        $return = $this->completedReturn($order, [$lines[0]->id => 1], 'R2026-0001', WebReturn::APPROVED);

        // Setting off (default): approval changes nothing.
        WebReturnApproved::dispatch($return->id, $order->id);
        $this->assertSame(0, Invoice::query()->where('kind', Invoice::CREDIT)->count());

        $this->saveSettings(['web_credit_on_approval' => true]);
        WebReturnApproved::dispatch($return->id, $order->id);
        WebReturnApproved::dispatch($return->id, $order->id);
        $credit = Invoice::query()->where('kind', Invoice::CREDIT)->sole();
        $this->assertSame($return->id, $credit->web_return_id);
        $this->assertSame(-1299, $credit->total_cents);

        // The completion finds the same credit note.
        $return->forceFill(['status' => WebReturn::COMPLETED])->save();
        WebReturnCompleted::dispatch($return->id, $order->id);
        $this->assertSame(1, Invoice::query()->where('kind', Invoice::CREDIT)->count());
    }

    /**
     * @param  array<string, bool|int>  $changes
     */
    private function saveSettings(array $changes): void
    {
        $settings = app(InvoiceSettings::class);
        $settings->save([...$settings->get(), ...$changes]);
    }

    /**
     * @param  array<string, int>  $pieces  order line id => pieces approved
     */
    private function completedReturn(WebOrder $order, array $pieces, string $number, string $status = WebReturn::COMPLETED): WebReturn
    {
        $return = new WebReturn;
        $return->forceFill(['web_order_id' => $order->id, 'number' => $number, 'status' => $status, 'reason' => 'niet_nodig'])->save();
        foreach ($pieces as $lineId => $qty) {
            $line = new WebReturnLine;
            $line->forceFill(['web_return_id' => $return->id, 'web_order_line_id' => $lineId, 'requested_qty' => $qty, 'qty' => $qty])->save();
        }

        return $return;
    }

    /**
     * An order of 3 x 12,99 and 2 x 4,50 plus 7,20 shipping, paid, with its invoice unless `invoiced` is false.
     *
     * @return array{0: WebOrder, 1: list<WebOrderLine>}
     */
    private function paidOrder(string $group = 'particulier', bool $invoiced = true, string $number = 'W2026-0001'): array
    {
        $order = new WebOrder;
        $order->forceFill([
            'number' => $number, 'customer_group' => $group, 'status' => 'verzonden', 'payment_method' => 'online', 'pay_status' => 'betaald',
            'name' => 'Jan Tuin', 'email' => 'jan@example.com',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071 AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'shipping_method' => 'dpd', 'shipping_excl_cents' => 595, 'shipping_vat_cents' => 125, 'prices_excl' => false,
            'excl_cents' => 0, 'vat_cents' => 0, 'total_incl_cents' => 3897 + 900 + 720, 'paid_at' => CarbonImmutable::now(),
        ])->save();
        $lines = [];
        foreach ([['Sproeier', 3, 1299, 1074, 21], ['Druppelslang', 2, 450, 413, 9]] as $position => [$name, $qty, $incl, $excl, $rate]) {
            $line = new WebOrderLine;
            $line->forceFill([
                'web_order_id' => $order->id, 'position' => $position, 'code' => 'C'.$position, 'base_code' => 'C'.$position, 'name' => $name, 'unit' => 'st',
                'qty' => $qty, 'vat_rate' => $rate, 'unit_excl_cents' => $excl, 'unit_incl_cents' => $incl,
                'line_excl_cents' => $excl * $qty, 'line_incl_cents' => $incl * $qty,
            ])->save();
            $lines[] = $line;
        }
        if ($invoiced) {
            WebOrderPaid::dispatch($order->id);
        }

        return [$order, $lines];
    }
}
