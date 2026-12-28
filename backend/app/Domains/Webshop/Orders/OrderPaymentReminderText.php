<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;
use Carbon\CarbonImmutable;

/**
 * The text of the payment reminder of an unpaid online order, word for word as the old shop sent it
 * (hub/backend/src/webshop/web-orders-mail.js `sendPaymentReminder`, mail types `betalingsherinnering` and
 * `betalingsherinnering_mislukt`): what is going on, until when the stock is held (or, once the hold is released, until
 * when the order can still be paid), the amount and the link. `tests/Unit/Pariteit/WinkelmailsTest.php` holds it to the
 * old output.
 *
 * @phpstan-type RemindedOrder array{number: string, name: string, total_incl_cents: int, failed: bool, reserved_until: ?string, released: bool, link: string}
 */
final class OrderPaymentReminderText
{
    public const string SUBJECT = 'Je bestelling {nummer} wacht nog op betaling';

    private const string TAIL = "{reservering}Reken je bestelling af ({bedrag}) via deze link:\n{link}\n\nHeb je al betaald, of wil je de bestelling niet meer? Dan hoef je niets te doen: een niet betaalde bestelling vervalt vanzelf. Antwoord op deze mail als je hulp nodig hebt. Je krijgt deze herinnering één keer.";

    public const string BODY_OPEN = "Beste {klant},\n\nJe hebt bestelling {nummer} geplaatst, maar de betaling is nog niet afgerond, dus we hebben hem nog niet kunnen verwerken.\n\n".self::TAIL;

    public const string BODY_FAILED = "Beste {klant},\n\nDe betaling van je bestelling {nummer} is niet gelukt, dus we hebben hem nog niet kunnen verwerken.\n\n".self::TAIL;

    /** A sales order that is paid up front (Melding: TAK-0540): it does not lapse by itself, so the mail does not say so. */
    public const string BODY_PREPAID = "Beste {klant},\n\nWe hebben de betaling van bestelling {nummer} nog niet ontvangen. Zodra het bedrag van {bedrag} binnen is, gaan we ermee aan de slag.\n\n{betaalwijze}\n\nHeb je al betaald? Dan hoef je niets te doen. Wil je de bestelling niet meer of heb je een vraag, antwoord dan op deze mail. Je krijgt deze herinnering één keer.";

    /** Dutch month names, as Intl nl-NL writes them in a long date. */
    private const array MONTHS = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

    /**
     * Subject and paragraphs of the reminder.
     *
     * @param  RemindedOrder  $order
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function mail(array $order): array
    {
        $until = $order['reserved_until'] !== null && $order['reserved_until'] !== '' ? self::moment($order['reserved_until']) : '';
        $values = [
            'klant' => self::safeName($order['name']),
            'nummer' => $order['number'],
            'bedrag' => OrderConfirmationText::euro($order['total_incl_cents']),
            'link' => $order['link'],
            // An unpaid order holds its stock only briefly: after the release the mail no longer promises a reservation.
            'reservering' => $until === '' ? '' : ($order['released']
                ? 'Je kunt je bestelling nog afrekenen tot '.$until.', zolang de voorraad strekt. '
                : 'We houden de artikelen voor je gereserveerd tot '.$until.'. '),
        ];

        $text = MailTexts::resolve($order['failed'] ? 'reminder_failed' : 'reminder_open', ['subject' => self::SUBJECT, 'body' => $order['failed'] ? self::BODY_FAILED : self::BODY_OPEN]);

        return [
            'subject' => MailTemplate::subject($text['subject'], $values),
            'paragraphs' => MailTemplate::paragraphs($text['body'], $values),
        ];
    }

    /**
     * Subject and paragraphs of the reminder of a prepaid sales order; `how` is the same payment text as in its confirmation.
     *
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function prepaid(string $number, string $name, int $amountCents, string $how): array
    {
        $values = ['klant' => self::safeName($name), 'nummer' => $number, 'bedrag' => OrderConfirmationText::euro($amountCents), 'betaalwijze' => $how];
        $text = MailTexts::resolve('reminder_prepaid', ['subject' => self::SUBJECT, 'body' => self::BODY_PREPAID]);

        return ['subject' => MailTemplate::subject($text['subject'], $values), 'paragraphs' => MailTemplate::paragraphs($text['body'], $values)];
    }

    /**
     * A name fit for the greeting of an unrequested mail: no links, addresses or line breaks, at most 60 characters,
     * otherwise "klant" (old `safeName`).
     */
    public static function safeName(string $name): string
    {
        $text = (string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $name);
        $text = (string) preg_replace('~https?://\S*|www\.\S*|\S+@\S+~iu', '', $text);
        $text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 60);

        return $text !== '' ? $text : 'klant';
    }

    /** A moment as "13 december 2026 om 21:05" in Amsterdam time (Intl nl-NL, long date and short time). */
    public static function moment(string $iso): string
    {
        $local = CarbonImmutable::parse($iso)->setTimezone('Europe/Amsterdam');

        return $local->day.' '.self::MONTHS[$local->month - 1].' '.$local->year.' om '.$local->format('H:i');
    }
}
