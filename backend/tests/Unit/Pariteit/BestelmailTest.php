<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Orders\OrderConfirmationText;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type ConfirmedOrder from OrderConfirmationText
 *
 * @phpstan-type Mail array{subject: string, paragraphs: list<string>}
 * @phpstan-type OrderMailCase array{input: ConfirmedOrder, customer: Mail, company: Mail}
 *
 * Parity of the webshop order confirmation with the old shop (hub/backend/src/webshop/web-orders-mail.js
 * `sendPlaced`). The golden file holds generated orders (consumer and business, VAT shifted, pickup and delivery, a
 * different billing address, a note, a guest link) with the mail the old shop sent to the customer and the notice to
 * the company (scripts/omzetting/pariteit/bestelmail.mjs); the new texts must be the same, character for character.
 * On purpose different since TAK-0370: a business order gets no withdrawal text and the texts name the return policy.
 */
final class BestelmailTest extends TestCase
{
    public function test_the_order_confirmation_and_the_company_notice_match_the_old_shop(): void
    {
        $decoded = json_decode(LeadTimes::inWorkingDays((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/bestelmail.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        /** @var list<OrderMailCase> $cases */
        $cases = $decoded['cases'] ?? [];
        $this->assertNotEmpty($cases);
        foreach ($cases as $index => $case) {
            $this->assertSame($case['customer'], OrderConfirmationText::customer($case['input']), "case {$index}: customer mail");
            $this->assertSame($case['company'], OrderConfirmationText::company($case['input']), "case {$index}: company notice");
        }
    }

    public function test_a_prepaid_sales_order_asks_for_the_payment_and_confirms_it(): void
    {
        $order = [
            'number' => 'VO-2026-0007', 'name' => 'Jan Tuin', 'company' => 'Tuin BV', 'email' => 'klant@example.com', 'paid' => false, 'business' => true, 'vat_shifted' => false, 'vat_number' => null,
            'lines' => [['code' => 'A-1', 'name' => 'Sproeier', 'qty' => 1, 'line_excl_cents' => 10000, 'line_incl_cents' => 12100]], 'total_incl_cents' => 12100,
            'by_rate' => [['rate' => 21, 'excl_cents' => 10000, 'vat_cents' => 2100]], 'shipping' => ['method' => 'ophalen', 'label' => 'Ophalen', 'excl_cents' => 0, 'incl_cents' => 0],
            'address' => ['street' => 'Kerkweg 12', 'postcode' => '8071 AB', 'city' => 'Nunspeet'], 'billing_address' => null, 'note' => null, 'link' => null, 'eta' => null, 'cooling_off_days' => null,
        ];
        $transfer = "Maak €\u{00A0}60,50 over naar NL00BANK0123456789, onder vermelding van VO-2026-0007.";
        $ask = implode("\n", OrderConfirmationText::customer([...$order, 'prepay' => ['amount_cents' => 6050, 'transfer' => $transfer, 'page' => 'https://shop.test/bestelling/x/']])['paragraphs']);
        // The deposit is already off the amount to pay.
        $this->assertStringContainsString("Je betaalt deze bestelling vooraf: €\u{00A0}60,50.", $ask);
        $this->assertStringContainsString($transfer, $ask);
        $this->assertStringContainsString('https://shop.test/bestelling/x/', $ask);
        $this->assertStringNotContainsString('op rekening', mb_strtolower($ask));
        $this->assertStringContainsString('We sturen je de betaalgegevens', implode("\n", OrderConfirmationText::customer([...$order, 'prepay' => ['amount_cents' => 6050, 'transfer' => '', 'page' => null]])['paragraphs']));

        $received = implode("\n", OrderConfirmationText::customer([...$order, 'paid' => true, 'received' => true])['paragraphs']);
        $this->assertStringContainsString('We hebben je betaling van', $received);
        $this->assertStringNotContainsString('online betaald', $received);
    }
}
