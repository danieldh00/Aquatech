<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;

/**
 * The texts of the order confirmation, word for word as the old shop sent them (hub/backend/src/webshop/
 * web-orders-mail.js `sendPlaced`, mail types `order_betaald` and `order_rekening`): to the customer the lines, the
 * totals (a business customer excl. VAT with the VAT per rate, or "btw verlegd"), shipping, delivery and billing
 * address, the note, the indicative delivery time, the personal link of a guest and the legal text at the bottom; to the
 * company a notice with the same details. `cooling_off_days` is null for a business order: that mail says nothing about
 * returns (Melding: TAK-0370). A prepaid sales order (Melding: TAK-0371) has its own texts: asking for the payment (`prepay`)
 * and confirming that it came in (`received`). `tests/Unit/Pariteit/BestelmailTest.php` holds it to the old output.
 *
 * @phpstan-type Place array{street: string, postcode: string, city: string}
 * @phpstan-type ConfirmedOrder array{number: string, name: string, company: string, email: string, paid: bool, business: bool, vat_shifted: bool, vat_number: ?string, lines: list<array{code: string, name: string, qty: int, line_excl_cents: int, line_incl_cents: int}>, total_incl_cents: int, by_rate: list<array{rate: int, excl_cents: int, vat_cents: int}>, shipping: array{method: string, label: string, excl_cents: int, incl_cents: int}|null, address: Place, billing_address: Place|null, note: ?string, link: ?string, eta?: array{text: string, min: int|null, max: int|null, day_type: string|null}|null, cooling_off_days: int|null, supplier_delivers?: bool, received?: bool, received_cents?: int|null, added_cents?: int, prepay?: array{amount_cents: int, transfer: string, page: string|null}|null}
 */
final class OrderConfirmationText
{
    /** What the texts below promise; not true for goods a supplier delivers, because nobody mails about those (Melding: TAK-0649). */
    private const string PROMISE = 'Zodra je bestelling onderweg is of klaarstaat, laten we het je weten.';

    private const string NO_PROMISE = 'Hoe ver je levering is, zie je bij je bestelling in de webshop.';

    public const string SUBJECT = 'Bevestiging van je bestelling {nummer}';

    public const string BODY_PAID = "Beste {klant},\n\nBedankt voor je bestelling en je betaling. We hebben beide ontvangen en reserveren de artikelen voor je.\n\n{bestelling}\n\n{levertijd}\n\nJe hebt {bedrag} online betaald. Je ontvangt de factuur van ons. Zodra je bestelling onderweg is of klaarstaat, laten we het je weten.\n\n{statuslink}";

    public const string BODY_ON_ACCOUNT = "Beste {klant},\n\nBedankt voor je bestelling. We hebben hem ontvangen en reserveren de artikelen voor je.\n\n{bestelling}\n\n{levertijd}\n\nJe bestelling gaat op rekening: je ontvangt de factuur van ons. Zodra je bestelling onderweg is of klaarstaat, laten we het je weten.\n\n{statuslink}";

    public const string BODY_PREPAID = "Beste {klant},\n\nBedankt voor je bestelling. We hebben hem ontvangen.\n\n{bestelling}\n\n{levertijd}\n\nJe betaalt deze bestelling vooraf: {bedrag}. Zodra je betaling binnen is, maken we je bestelling klaar en ontvang je de factuur.\n\n{betaalwijze}\n\n{statuslink}";

    /** The deposit of the quote covers the whole order. */
    public const string BODY_COVERED = "Beste {klant},\n\nBedankt voor je bestelling. We hebben hem ontvangen.\n\n{bestelling}\n\n{levertijd}\n\nDe aanbetaling op de offerte dekt deze bestelling: je betaalt niets extra. Is de aanbetaling betaald, dan maken we je bestelling klaar en ontvang je de factuur.\n\n{statuslink}";

    public const string BODY_RECEIVED = "Beste {klant},\n\nWe hebben je betaling van {bedrag} ontvangen. We maken je bestelling klaar.\n\n{bestelling}\n\n{levertijd}\n\nJe ontvangt de factuur van ons. Zodra je bestelling onderweg is of klaarstaat, laten we het je weten.\n\n{statuslink}";

    /**
     * Subject and paragraphs of the mail to the customer.
     *
     * @param  ConfirmedOrder  $order
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function customer(array $order): array
    {
        $link = (string) $order['link'];
        $days = $order['cooling_off_days'];
        $prepay = $order['prepay'] ?? null;
        $covered = ($order['received'] ?? false) && ($order['received_cents'] ?? null) === 0;
        $values = [
            'klant' => $order['name'],
            'nummer' => $order['number'],
            'bedrag' => self::euro($prepay['amount_cents'] ?? $order['received_cents'] ?? $order['total_incl_cents']),
            'betaalwijze' => $prepay === null ? '' : self::howToPay($prepay),
            'bestelling' => self::details($order),
            'levertijd' => self::etaSentence($order),
            'statuslink' => $link !== '' ? 'Bekijk de status van je bestelling'.($days !== null ? ', download de factuur of vraag een retour aan' : ' of download de factuur')." via deze persoonlijke link (bewaar deze mail en deel de link niet):\n".$link : '',
        ];
        // The withdrawal text is legal and always stands at the bottom of a consumer's mail.
        $legal = $days === null ? 'Onze algemene voorwaarden en privacyverklaring staan onderaan elke pagina van de webshop.'
            : 'Als consument kun je binnen '.$days.' dagen na ontvangst herroepen: '.($link !== '' ? 'open je bestelling via de link hierboven' : 'log in')
                .' en kies bij je bestelling Retour aanvragen, of antwoord op deze mail. Onze algemene voorwaarden, de privacyverklaring en het retourbeleid met het modelformulier voor herroeping staan onderaan elke pagina van de webshop.';

        [$key, $body] = match (true) {
            $prepay !== null && $prepay['amount_cents'] <= 0 => ['confirmation_covered', self::BODY_COVERED],
            $prepay !== null => ['confirmation_prepaid', self::BODY_PREPAID],
            // Nothing was received for an order that the deposit covered, also when lines were added later.
            $covered => ['confirmation_covered', self::BODY_COVERED],
            $order['received'] ?? false => ['confirmation_received', self::BODY_RECEIVED],
            $order['paid'] => ['confirmation_paid', self::BODY_PAID],
            default => ['confirmation_account', self::BODY_ON_ACCOUNT],
        };
        $text = MailTexts::resolve($key, ['subject' => self::SUBJECT, 'body' => $body]);
        if ($order['supplier_delivers'] ?? false) {
            $text['body'] = str_replace(self::PROMISE, self::NO_PROMISE, $text['body']);
        }
        $added = $order['added_cents'] ?? 0;

        return [
            'subject' => MailTemplate::subject($text['subject'], $values),
            'paragraphs' => [
                ...MailTemplate::paragraphs($text['body'], $values),
                ...($added > 0 ? ['Voor wat '.($covered ? 'later' : 'na je betaling').' is toegevoegd ('.self::euro($added).') ontvang je een aparte factuur.'] : []),
                $legal,
            ],
        ];
    }

    /**
     * How a prepaid order is paid: by bank transfer (when the bank account is filled in) and online (when that is on).
     *
     * @param  array{amount_cents: int, transfer: string, page: string|null}  $prepay
     */
    public static function howToPay(array $prepay): string
    {
        $ways = $prepay['transfer'] === '' ? [] : [$prepay['transfer']];
        if ($prepay['page'] !== null) {
            $ways[] = ($ways === [] ? 'Heb' : 'Of betaal online: heb')." je een account in de webshop, log dan in en open je bestelling:\n".$prepay['page'];
        }

        return $ways === [] ? 'We sturen je de betaalgegevens; je kunt ook op deze mail antwoorden.' : implode("\n\n", $ways);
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
                'Nieuwe webshopbestelling '.$order['number'].' van '.$who.' ('.$order['email'].')'.($order['paid'] ? (($order['received'] ?? false) ? ', betaling ontvangen' : ', online betaald') : (($order['prepay'] ?? null) === null ? '' : ($order['prepay']['amount_cents'] <= 0 ? ', gedekt door de aanbetaling' : ', wacht op betaling'))).'.',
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
        if ($eta['min'] === null || $eta['max'] === null || trim($eta['text']) === '') {
            return 'Levertijd op aanvraag: we laten je weten wanneer je bestelling geleverd kan worden.';
        }
        $start = $eta['max'] === 0 ? 'Je bestelling kan direct worden verzonden' : 'Leverbaar in '.trim($eta['text']);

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
