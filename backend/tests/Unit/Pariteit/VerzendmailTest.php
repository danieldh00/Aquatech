<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Orders\ShipmentText;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type ShippedOrder from ShipmentText
 *
 * @phpstan-type ShipmentCase array{input: ShippedOrder, expected: array{subject: string, paragraphs: list<string>}}
 *
 * Parity of the shipping mail with the old shop (hub/backend/src/webshop/web-orders-mail.js `sendShipment`): a whole
 * order in one shipment, the last shipment of an order in parts and a partial shipment with backorder, by DPD with and
 * without track & trace code and for pickup (scripts/omzetting/pariteit/verzendmail.mjs). The new text must be the
 * same, character for character. Pallet and own delivery deliberately leave "met DPD" out (see ShipmentText).
 */
final class VerzendmailTest extends TestCase
{
    public function test_the_shipping_mail_matches_the_old_shop(): void
    {
        $decoded = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/verzendmail.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        /** @var list<ShipmentCase> $cases */
        $cases = $decoded['cases'] ?? [];
        $this->assertNotEmpty($cases);
        foreach ($cases as $index => $case) {
            $this->assertSame($case['expected'], ShipmentText::customer($case['input']), "case {$index}");
        }
    }

    public function test_pallet_and_own_delivery_do_not_mention_dpd(): void
    {
        $order = [
            'number' => 'W2026-0001', 'name' => 'Jan', 'carrier' => 'pallet', 'tracking_code' => null, 'tracking_url' => null,
            'partial' => false, 'only_shipment' => false, 'business' => false, 'order_lines' => [],
            'shipped' => [['qty' => 2, 'name' => 'Pomp', 'code' => 'P1']], 'backorder' => [], 'pickup_address' => '', 'link' => null,
        ];
        $this->assertSame('Je bestelling W2026-0001 is onderweg.', ShipmentText::customer($order)['paragraphs'][1]);
        $this->assertSame('Een deel van je bestelling W2026-0001 is onderweg.', ShipmentText::customer([...$order, 'carrier' => 'eigen', 'partial' => true])['paragraphs'][1]);
    }
}
