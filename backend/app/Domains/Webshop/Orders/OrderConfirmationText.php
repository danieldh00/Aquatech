<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;

/**
 * The texts of the order confirmation, word for word as the old shop sent them (hub/backend/src/webshop/
 * web-orders-mail.js `sendPlaced`, mail types `order_betaald` and `order_rekening`): to the customer the lines, the
 * totals (a business customer excl. VAT with the VAT per rate, or "btw verlegd"), shipping, delivery and billing
 * address, the note, the indicative delivery time, the personal link of a guest and the legal withdrawal text; to the company a notice with the same
 * details. `tests/Unit/Pariteit/BestelmailTest.php` holds it to the old output.
 *
 * @phpstan-type Place array{street: string, postcode: string, city: string}
 * @phpstan-type ConfirmedOrder array{number: string, name: string, company: string, email: string, paid: bool, business: bool, vat_shifted: bool, vat_number: ?string, lines: list<array{code: string, name: string, qty: int, line_excl_cents: int, line_incl_cents: int}>, total_incl_cents: int, by_rate: list<array{rate: int, excl_cents: int, vat_cents: int}>, shipping: array{method: string, label: string, excl_cents: int, incl_cents: int}|null, address: Place, billing_address: Place|null, note: ?string, link: ?string, eta?: array{text: string, min: int|null, max: int|null, day_type: string|null}|null}
 */
final class OrderConfirmationText
{
    /** Days a consumer has to withdraw (old legal-pages.js WITHDRAWAL_DAYS). */
    public const int WITHDRAWAL_DAYS = 14;

    public const string SUBJECT = 'Bevestiging van je bestelling {nummer}';

    public const string BODY_PAID = "Beste {klant},\n\nBedankt voor je bestelling en je betaling. We hebben beide ontvangen en reserveren de artikelen voor je.\n\n{bestelling}\n\n{levertijd}\n\nJe hebt {bedrag} online betaald. Je ontvangt de factuur van ons. Zodra je bestelling onderweg is of klaarstaat, laten we het je weten.\n\n{statuslink}";

    public const string BODY_ON_ACCOUNT = "Beste {klant},\n\nBedankt voor je bestelling. We hebben hem ontvangen en reserveren de artikelen voor je.\n\n{bestelling}\n\n{levertijd}\n\nJe bestelling gaat op rekening: je ontvangt de factuur van ons. Zodra je bestelling onderweg is of klaarstaat, laten we het je weten.\n\n{statuslink}";

    /**
     * Subject and paragraphs of the mail to the customer.
     *
     * @param  ConfirmedOrder  $order
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function customer(array $order): array
    {
        $link = (string) $order['link'];
        $values = [
            'klant' => $order['name'],
            'nummer' => $order['number'],
            'bedrag' => self::euro($order['total_incl_cents']),
            'bestelling' => self::details($order),
            'levertijd' => self::etaSentence($order),
            'statuslink' => $link !== '' ? "Bekijk de status van je bestelling, download de factuur of vraag een retour aan via deze persoonlijke link (bewaar deze mail en deel de link niet):\n".$link : '',
        ];
        // The withdrawal text is legal and always stands at the bottom.
        $withdrawal = 'Als consument kun je binnen '.self::WITHDRAWAL_DAYS.' dagen na ontvangst herroepen: '.($link !== '' ? 'open je bestelling via de link hierboven' : 'log in')
            .' en kies bij je bestelling Retour aanvragen, of antwoord op deze mail. Onze algemene voorwaarden, privacyverklaring en het herroepingsrecht met modelformulier staan onderaan elke pagina van de webshop.';

        $text = MailTexts::resolve($order['paid'] ? 'confirmation_paid' : 'confirmation_account', ['subject' => self::SUBJECT, 'body' => $order['paid'] ? self::BODY_PAID : self::BODY_ON_ACCOUNT]);

        return [
            'subject' => MailTemplate::subject($text['subject'], $values),
            'paragraphs' => [...MailTemplate::paragraphs($text['body'], $values), $withdrawal],
        ];
    }

    /**
     * Subject and paragraphs of the notice to the company (never the personal link of a guest).
     *
     * @param  ConfirmedOrder  $order
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function company(array $order): array
    {
        $who = $order['company'] !== '' ? $order['company'] : $order['name'];
        $eta = self::etaSentence($order);

        return [
            'subject' => 'Nieuwe webshopbestelling '.$order['number'],
            'paragraphs' => [
                'Nieuwe webshopbestelling '.$order['number'].' van '.$who.' ('.$order['email'].')'.($order['paid'] ? ', online betaald' : '').'.',
                self::details($order),
                ...($eta !== '' ? ['Aan de klant doorgegeven: '.$eta] : []),
            ],
        ];
    }

    /**
     * The delivery-time sentence of the old shop (delivery-times.js `etaSentence`): nothing for pickup or without a
     * snapshot, "op aanvraag" without days, otherwise the range, always with the note that it is indicative.
     *
     * @param  ConfirmedOrder  $order
     */
    public static function etaSentence(array $order): string
    {
        $eta = $order['eta'] ?? null;
        if ($eta === null || $order['shipping'] === null || $order['shipping']['method'] === 'ophalen') {
            return '';
        }
        if ($eta['min'] === null || $eta['max'] === null) {
            return 'Levertijd op aanvraag: we laten je weten wanneer je bestelling geleverd kan worden.';
        }
        $start = $eta['max'] === 0 ? 'Je bestelling kan direct worden verzonden' : 'Verwachte levertijd: '.trim('ca. '.trim($eta['text']));

        return $start.'. Dit is een indicatie en geen toezegging: we zijn afhankelijk van externe partijen.';
    }

    /**
     * The order as text: the lines, the totals, shipping and address, and the note.
     *
     * @param  ConfirmedOrder  $order
     */
    private static function details(array $order): string
    {
        $note = (string) $order['note'];

        return 'Bestelling '.$order['number']."\n\n".self::lines($order)."\n\n".self::totals($order)."\n\n".self::shipping($order).($note !== '' ? "\n\nJe opmerking: ".$note : '');
    }

    /**
     * One line per article; a business customer sees amounts excl. VAT.
     *
     * @param  ConfirmedOrder  $order
     */
    private static function lines(array $order): string
    {
        return implode("\n", array_map(static fn (array $line): string => $line['qty'].' × '.$line['name'].' ('.$line['code'].'): '
            .self::euro($order['business'] ? $line['line_excl_cents'] : $line['line_incl_cents']).($order['business'] ? ' excl. btw' : ''), $order['lines']));
    }

    /**
     * The totals: a consumer only the total incl. VAT; a business customer excl. VAT, the VAT per rate and the total.
     *
     * @param  ConfirmedOrder  $order
     */
    private static function totals(array $order): string
    {
        $total = self::euro($order['total_incl_cents']);
        if (! $order['business']) {
            return 'Totaal incl. btw: '.$total;
        }
        if ($order['vat_shifted']) {
            return 'Totaal (btw verlegd naar de afnemer'.(($order['vat_number'] ?? '') !== '' ? ', btw-nummer '.$order['vat_number'] : '').'): '.$total;
        }
        $excl = array_sum(array_column($order['by_rate'], 'excl_cents'));
        $rows = ['Totaal excl. btw: '.self::euro($excl)];
        foreach ($order['by_rate'] as $row) {
            if ($row['rate'] > 0) {
                $rows[] = 'Btw '.$row['rate'].'% over '.self::euro($row['excl_cents']).': '.self::euro($row['vat_cents']);
            }
        }
        $rows[] = 'Totaal incl. btw: '.$total;

        return implode("\n", $rows);
    }

    /**
     * Shipping with its price, then the delivery address (and the billing address when it differs), or the pickup note.
     *
     * @param  ConfirmedOrder  $order
     */
    private static function shipping(array $order): string
    {
        $shipping = $order['shipping'];
        if ($shipping !== null && $shipping['method'] === 'ophalen') {
            return 'Verzending: '.$shipping['label']." (gratis)\nJe haalt de bestelling zelf op.";
        }
        $exclusive = $order['business'] && ! $order['vat_shifted'];
        $text = '';
        if ($shipping !== null) {
            $price = $shipping['incl_cents'] > 0
                ? self::euro($exclusive ? $shipping['excl_cents'] : $shipping['incl_cents']).($exclusive ? ' excl. btw' : ($order['vat_shifted'] ? ' (btw verlegd)' : ''))
                : 'gratis';
            $text = 'Verzending: '.$shipping['label'].' ('.$price.")\n\n";
        }
        $text .= "Afleveradres:\n".self::place($order, $order['address']);
        $billing = $order['billing_address'];
        if ($billing !== null && $billing['street'] !== '') {
            $text .= "\n\nFactuuradres:\n".self::place($order, $billing);
        }

        return $text;
    }

    /**
     * Company, name, street and postcode with city, one per line.
     *
     * @param  ConfirmedOrder  $order
     * @param  Place  $place
     */
    private static function place(array $order, array $place): string
    {
        return implode("\n", array_filter([$order['company'], $order['name'], $place['street'], $place['postcode'].' '.$place['city']], static fn (string $part): bool => $part !== ''));
    }

    /** Cents as the old shop wrote euros (Intl nl-NL): "€ 1.234,50", a non-breaking space after the sign. */
    public static function euro(int $cents): string
    {
        return "€\u{00A0}".($cents < 0 ? '-' : '').number_format(abs($cents) / 100, 2, ',', '.');
    }
}
