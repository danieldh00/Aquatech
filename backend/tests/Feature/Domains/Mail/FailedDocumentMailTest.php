<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceMail;
use App\Domains\Purchasing\Mail\PurchaseOrderMail;
use App\Domains\Purchasing\Mail\SupplierTrackingMail;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteMail;
use App\Domains\Suppliers\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A document mail the queue gives up on is reported on its record, so nobody waits for an answer to a mail that never
 * left (Melding: TAK-0527).
 */
final class FailedDocumentMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_quote_says_that_its_mail_failed_unless_it_was_mailed_again(): void
    {
        $quote = new Quote;
        $quote->forceFill([
            'number' => 'T2026-0001', 'status' => 'verzonden', 'customer' => ['name' => 'Klant'], 'quote_date' => '2026-12-01', 'valid_until' => '2026-12-31',
            'vat_breakdown' => [], 'sent_at' => now(), 'sent_to' => 'klant@example.nl',
        ])->save();
        $mail = new QuoteMail($quote->id, 'Offerte', 'Tekst');

        $this->travel(80)->minutes();
        $quote->forceFill(['sent_at' => now()])->save();
        $mail->failed(null);
        $this->assertNull($quote->refresh()->send_error, 'a newer mail decides');

        $quote->forceFill(['sent_at' => now()->subMinutes(80)])->save();
        $mail->failed(null);
        $this->assertStringContainsString('kon niet worden verstuurd', (string) $quote->refresh()->send_error);
        $this->assertStringNotContainsString('klant@example.nl', (string) $quote->send_error, 'not everybody may see the address');
        $this->assertSame('verzonden', $quote->status);

        $quote->forceFill(['send_error' => null])->save();
        (new QuoteMail($quote->id, 'Herinnering', 'Tekst', reminder: true))->failed(null);
        $this->assertNull($quote->refresh()->send_error, 'the quote itself did arrive');
    }

    public function test_an_invoice_is_not_sent_after_a_failed_mail(): void
    {
        $invoice = new Invoice;
        $invoice->forceFill([
            'number' => 'F2026-0001', 'kind' => 'factuur', 'status' => 'definitief', 'customer_name' => 'Klant', 'customer' => ['name' => 'Klant'],
            'invoice_date' => '2026-12-01', 'due_date' => '2026-12-15', 'vat_breakdown' => [], 'sent_at' => now(), 'sent_to' => 'klant@example.nl',
        ])->save();
        (new InvoiceMail($invoice->id, 'Factuur', 'Tekst'))->failed(null);
        $invoice->refresh();
        $this->assertNull($invoice->sent_at);
        $this->assertStringContainsString('kon niet worden verstuurd', (string) $invoice->send_error);
        $this->assertStringNotContainsString('klant@example.nl', (string) $invoice->send_error);

        // Mailed before: that delivery stays on the invoice.
        $before = now()->subMonths(3)->startOfSecond();
        $invoice->forceFill(['sent_at' => now()])->save();
        (new InvoiceMail($invoice->id, 'Factuur', 'Tekst', $before->getTimestamp(), 'eerder@example.nl'))->failed(null);
        $this->assertTrue($invoice->refresh()->sent_at?->equalTo($before));
        $this->assertSame('eerder@example.nl', $invoice->sent_to, 'the address of that delivery');
    }

    public function test_a_purchase_order_and_a_tracking_code_count_as_not_mailed(): void
    {
        $order = new PurchaseOrder;
        $order->forceFill([
            'number' => 'IO2026-0001', 'supplier_id' => Supplier::query()->create(['name' => 'Leverancier'])->id, 'status' => PurchaseOrder::ORDERED,
            'mail_sent_at' => now(), 'mail_sent_to' => 'orders@example.nl', 'tracking_code' => '3SABC', 'tracking_mailed_code' => '3SABC', 'tracking_mailed_at' => now(),
        ])->save();
        (new PurchaseOrderMail($order->id, 'Bestelling', 'Tekst'))->failed(null);
        (new SupplierTrackingMail('Track & trace', 'Tekst', $order->id, '3SOUD'))->failed(null);
        $order->refresh();
        $this->assertNull($order->mail_sent_at);
        $this->assertStringContainsString('orders@example.nl', (string) $order->mail_error);
        $this->assertSame('3SABC', $order->tracking_mailed_code, 'another code was mailed since');

        (new SupplierTrackingMail('Track & trace', 'Tekst', $order->id, '3SABC'))->failed(null);
        $this->assertSame('', $order->refresh()->tracking_mailed_code);
    }
}
