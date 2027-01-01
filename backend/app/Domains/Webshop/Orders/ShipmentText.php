<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;

/**
 * The text of the shipping mail, word for word as the old shop sent it (hub/backend/src/webshop/web-orders-mail.js
 * `sendShipment`, mail types `verzonden`, `verzonden_volgcode`, `klaar_ophalen` and their `deel_` variants): a whole
 * order in one shipment lists its lines with prices, a later or partial shipment only what is in it, and a partial
 * shipment says what stays on backorder (with the expected date when known). Deliberate difference: the old text said
 * "met DPD" for every carrier; pallet and own delivery have no track & trace, so their mail leaves DPD and the
 * promised code out. `tests/Unit/Pariteit/VerzendmailTest.php` holds it to the old output.
 *
 * @phpstan-type ShippedOrder array{number: string, name: string, carrier: string, tracking_code: ?string, tracking_url: ?string, partial: bool, only_shipment: bool, business: bool, order_lines: list<array{code: string, name: string, qty: int, line_excl_cents: int, line_incl_cents: int}>, shipped: list<array{qty: int, name: string, code: string}>, backorder: list<array{qty: int, name: string, code: string, expected: ?string, lead?: ?string}>, pickup_address: string, link: ?string}
 */
final class ShipmentText
{
    /** @var array<string, array{subject: string, body: string}> */
    public const array TYPES = [
        'verzonden_volgcode' => ['subject' => 'Je bestelling {nummer} is onderweg (volgcode {volgcode})', 'body' => "Beste {klant},\n\nJe bestelling {nummer} is onderweg. Volg je pakket met de code {volgcode}: {volglink}\n\n{bestelling}\n\n{bestellink}\n\n{backorder}"],
        'verzonden' => ['subject' => 'Je bestelling {nummer} is onderweg', 'body' => "Beste {klant},\n\nJe bestelling {nummer} is onderweg met DPD. Zodra we de volgcode hebben, sturen we hem je toe.\n\n{bestelling}\n\n{bestellink}\n\n{backorder}"],
        'klaar_ophalen' => ['subject' => 'Je bestelling {nummer} staat klaar', 'body' => "Beste {klant},\n\nJe bestelling {nummer} staat klaar om op te halen.\n\nOphaaladres:\n{ophaaladres}\n\n{bestelling}\n\n{bestellink}\n\n{backorder}"],
        'deel_verzonden_volgcode' => ['subject' => 'Een deel van je bestelling {nummer} is onderweg', 'body' => "Beste {klant},\n\nEen deel van je bestelling {nummer} is onderweg. Volg het pakket met de code {volgcode}: {volglink}\n\n{bestelling}\n\n{bestellink}\n\n{backorder}"],
        'deel_verzonden' => ['subject' => 'Een deel van je bestelling {nummer} is onderweg', 'body' => "Beste {klant},\n\nEen deel van je bestelling {nummer} is onderweg met DPD.\n\n{bestelling}\n\n{bestellink}\n\n{backorder}"],
        'deel_klaar_ophalen' => ['subject' => 'Een deel van je bestelling {nummer} is klaar', 'body' => "Beste {klant},\n\nEen deel van je bestelling {nummer} staat klaar om op te halen.\n\nOphaaladres:\n{ophaaladres}\n\n{bestelling}\n\n{bestellink}\n\n{backorder}"],
    ];

    /**
     * Subject and paragraphs of the shipping mail.
     *
     * @param  ShippedOrder  $order
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function customer(array $order): array
    {
        $pickup = $order['carrier'] === 'ophalen';
        $tracking = ! $pickup && ($order['tracking_code'] ?? '') !== '' ? (string) $order['tracking_code'] : null;
        $key = ($order['partial'] ? 'deel_' : '').($pickup ? 'klaar_ophalen' : ($tracking !== null ? 'verzonden_volgcode' : 'verzonden'));
        $type = MailTexts::resolve('shipment_'.$key, self::TYPES[$key]);
        $body = $type['body'];
        if ($order['carrier'] !== 'dpd' && ! $pickup) {
            $body = str_replace([' met DPD. Zodra we de volgcode hebben, sturen we hem je toe.', ' met DPD.'], ['.', '.'], $body);
        }
        if ($tracking !== null && ($order['tracking_url'] ?? '') === '') {
            // A code typed by hand for another carrier has no public link.
            $body = str_replace('{volgcode}: {volglink}', '{volgcode}', $body);
        }
        $backorder = implode("\n", array_map(static fn (array $line): string => $line['qty'].' × '.$line['name'].' ('.$line['code'].')'
            .($line['expected'] !== null ? ', verwacht '.self::date($line['expected']) : (($line['lead'] ?? null) !== null ? ', '.mb_lcfirst($line['lead']) : '')), $order['backorder']));
        $values = [
            'klant' => $order['name'],
            'nummer' => $order['number'],
            'volgcode' => $tracking ?? '',
            'volglink' => $tracking !== null ? (string) $order['tracking_url'] : '',
            'ophaaladres' => $order['pickup_address'],
            'bestelling' => 'Bestelling '.$order['number']."\n\n".self::shipped($order),
            'bestellink' => ($order['link'] ?? '') !== '' ? 'Je bestelling bekijken: '.$order['link'] : '',
            'backorder' => $backorder !== '' ? "Nog niet geleverd (backorder):\n".$backorder."\n\nZodra de rest binnen is, sturen we het je na. Je ontvangt dan opnieuw bericht." : '',
        ];

        return ['subject' => MailTemplate::subject($type['subject'], $values), 'paragraphs' => MailTemplate::paragraphs($body, $values)];
    }

    /**
     * A whole order in one shipment: every line with its price (business excl. VAT); otherwise only what is in it.
     *
     * @param  ShippedOrder  $order
     */
    private static function shipped(array $order): string
    {
        if ($order['only_shipment']) {
            return implode("\n", array_map(static fn (array $line): string => $line['qty'].' × '.$line['name'].' ('.$line['code'].'): '
                .OrderConfirmationText::euro($order['business'] ? $line['line_excl_cents'] : $line['line_incl_cents']).($order['business'] ? ' excl. btw' : ''), $order['order_lines']));
        }

        return implode("\n", array_map(static fn (array $line): string => $line['qty'].' × '.$line['name'].' ('.$line['code'].')', $order['shipped']));
    }

    /** An ISO date as the old mail wrote it: 5-3-2027. */
    private static function date(string $iso): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', substr($iso, 0, 10)));

        return $day.'-'.$month.'-'.$year;
    }
}
