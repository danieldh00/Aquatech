<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailTemplate;

/**
 * The text of the mail that tells a customer a payment is being refunded because it came in on an order that was already
 * cancelled or expired, or because the order was paid twice (a changed amount is new here), word for word as the old shop sent it
 * (hub/backend/src/webshop/web-orders-mail.js `sendLatePayment`). `tests/Unit/Pariteit/WinkelmailsTest.php` holds it to
 * the old output.
 *
 * @phpstan-type LatePaymentInput array{number: string, name: string, amount_cents: int, reason: 'dubbel'|'geannuleerd'|'bedrag', refunded: bool}
 */
final class LatePaymentText
{
    public const string SUBJECT = 'Je betaling voor bestelling {nummer} wordt teruggestort';

    /**
     * Subject and paragraphs of the mail.
     *
     * @param  LatePaymentInput  $input
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function mail(array $input): array
    {
        $amount = OrderConfirmationText::euro($input['amount_cents']);
        $what = match ($input['reason']) {
            'dubbel' => 'We hebben voor bestelling '.$input['number'].' twee keer een betaling ontvangen. De tweede betaling van '.$amount.' hoort er niet bij.',
            'geannuleerd' => 'We hebben je betaling van '.$amount.' voor bestelling '.$input['number'].' ontvangen, maar deze bestelling was al vervallen of geannuleerd. De bestelling wordt daarom niet geleverd.',
            'bedrag' => 'We hebben je betaling van '.$amount.' voor bestelling '.$input['number'].' ontvangen, maar het te betalen bedrag is intussen veranderd. De bestelling is daarom nog niet betaald.',
        };
        $back = $input['refunded']
            ? 'Het bedrag wordt automatisch teruggestort op de rekening waarmee je hebt betaald. Dat duurt meestal een paar werkdagen.'
            : 'We storten het bedrag zo snel mogelijk terug op de rekening waarmee je hebt betaald.';
        $more = match ($input['reason']) {
            'dubbel' => 'Je bestelling zelf verandert niet.',
            'geannuleerd' => 'Wil je de artikelen toch hebben? Plaats dan een nieuwe bestelling in de webshop.',
            'bedrag' => 'Open je bestelling opnieuw om het juiste bedrag te betalen.',
        };

        return [
            'subject' => MailTemplate::subject(self::SUBJECT, ['nummer' => $input['number']]),
            'paragraphs' => ['Beste '.OrderPaymentReminderText::safeName($input['name']).',', $what, $back, $more],
        ];
    }
}
