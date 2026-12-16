<?php

namespace App\Domains\Webshop\StockAlerts;

use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;

/**
 * The text of the stock alert mail, word for word as the old shop sent it (hub/backend/src/webshop/web-orders-mail.js
 * `sendStockAlert`, mail type `weer_op_voorraad`). `tests/Unit/Pariteit/WinkelmailsTest.php` holds it to the old output.
 */
final class StockAlertText
{
    public const string SUBJECT = '{artikel} is weer op voorraad';

    public const string BODY = "Goed nieuws,\n\n{artikel} (artikelnummer {code}) is weer te bestellen.{artikellink}\n\nJe krijgt deze mail eenmalig, omdat je bij dit artikel een voorraadmelding hebt aangevraagd. We hebben je e-mailadres daarna gewist.";

    /**
     * Subject and paragraphs; the link to the article only when the shop has a web address.
     *
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function mail(string $name, string $code, ?string $link): array
    {
        $values = ['artikel' => $name, 'code' => $code, 'artikellink' => $link !== null && $link !== '' ? "\n\nBekijk het artikel: ".$link : ''];

        $text = MailTexts::resolve('stock_alert', ['subject' => self::SUBJECT, 'body' => self::BODY]);

        return ['subject' => MailTemplate::subject($text['subject'], $values), 'paragraphs' => MailTemplate::paragraphs($text['body'], $values)];
    }
}
