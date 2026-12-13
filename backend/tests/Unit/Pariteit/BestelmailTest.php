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
 */
final class BestelmailTest extends TestCase
{
    public function test_the_order_confirmation_and_the_company_notice_match_the_old_shop(): void
    {
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/bestelmail.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        /** @var list<OrderMailCase> $cases */
        $cases = $decoded['cases'] ?? [];
        $this->assertNotEmpty($cases);
        foreach ($cases as $index => $case) {
            $this->assertSame($case['customer'], OrderConfirmationText::customer($case['input']), "case {$index}: customer mail");
            $this->assertSame($case['company'], OrderConfirmationText::company($case['input']), "case {$index}: company notice");
        }
    }
}
