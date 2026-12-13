<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLine;
use App\Domains\Invoices\Visma\VismaPayload;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

/**
 * The Visma invoice body against the old app (hub verkoop/visma.js invoiceBody): the discount goes per row as a
 * positive fraction of the regular subtotal, also on a credit invoice, and a deposit row gets no discount.
 */
final class VismaFactuurTest extends TestCase
{
    public function test_credit_invoice_rows_keep_a_positive_discount_fraction(): void
    {
        // Old app: Core.discountOf(details, subtotal).fraction = discount / subtotal; both are negative on a credit.
        $body = VismaPayload::invoice($this->invoice(Invoice::CREDIT, -1), 'klant-1', ['producten:21' => 'art-1', 'overig:21' => 'art-2'], [], 'visma-oud')['body'] ?? [];

        $this->assertSame([0.1, 0], $this->discounts($body));
        $this->assertTrue($body['IsCreditInvoice']);
        $this->assertSame('visma-oud', $body['CreditedInvoiceId']);
    }

    public function test_invoice_rows_get_the_same_fraction(): void
    {
        $body = VismaPayload::invoice($this->invoice(Invoice::INVOICE, 1), 'klant-1', ['producten:21' => 'art-1', 'overig:21' => 'art-2'], [], null)['body'] ?? [];

        $this->assertSame([0.1, 0], $this->discounts($body));
        $this->assertArrayNotHasKey('CreditedInvoiceId', $body);
    }

    /**
     * The DiscountPercentage of every article row (the text row 0 left out).
     *
     * @param  array<string, mixed>  $body
     * @return list<mixed>
     */
    private function discounts(array $body): array
    {
        $rows = $body['Rows'] ?? null;
        $this->assertIsArray($rows);
        $discounts = [];
        foreach (array_slice($rows, 1) as $row) {
            $this->assertIsArray($row);
            $discounts[] = $row['DiscountPercentage'] ?? null;
        }

        return $discounts;
    }

    /** An invoice of 100,00 with 10% discount and a deposit row, or its credit (sign -1). */
    private function invoice(string $kind, int $sign): Invoice
    {
        $invoice = new Invoice;
        $invoice->forceFill([
            'number' => 'F2026-0001', 'kind' => $kind, 'reference' => null, 'customer' => ['name' => 'Klant', 'address' => "Straat 1\n1234 AB Plaats"],
            'customer_name' => 'Klant', 'invoice_date' => '2026-12-13', 'due_date' => '2026-12-27', 'prices_incl' => false,
            'discount_total_cents' => $sign * 1000,
        ]);
        $regular = new InvoiceLine;
        $regular->forceFill(['description' => 'Sproeier', 'code' => 'SPR', 'quantity_hundredths' => $sign * 100, 'unit_price_cents' => 10000, 'amount_cents' => $sign * 10000, 'vat_rate' => 21, 'revenue_group' => 'producten', 'is_deposit' => false]);
        $deposit = new InvoiceLine;
        $deposit->forceFill(['description' => 'Aanbetaling', 'code' => null, 'quantity_hundredths' => 100, 'unit_price_cents' => $sign * -2000, 'amount_cents' => $sign * -2000, 'vat_rate' => 21, 'revenue_group' => 'overig', 'is_deposit' => true]);
        $invoice->setRelation('lines', new Collection([$regular, $deposit]));

        return $invoice;
    }
}
