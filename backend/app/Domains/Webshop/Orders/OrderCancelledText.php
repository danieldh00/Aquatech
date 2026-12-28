<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;

/**
 * The mail to the customer of a cancelled order (Melding: TAK-0544): cancelled by staff, with an optional reason, or lapsed because
 * the online payment never came in, with a link to order again. Both texts are editable in Mailteksten.
 */
final class OrderCancelledText
{
    public const string CANCELLED = 'order_cancelled';

    public const string LAPSED = 'order_lapsed';

    /** @var array<string, array{subject: string, body: string}> */
    public const array TEXTS = [
        self::CANCELLED => [
            'subject' => 'Je bestelling {nummer} is geannuleerd',
            'body' => "Beste {klant},\n\nWe hebben je bestelling {nummer} geannuleerd. De artikelen worden niet geleverd.\n\nReden: {reden}\n\nHeb je vragen, antwoord dan op deze mail.",
        ],
        self::LAPSED => [
            'subject' => 'Je bestelling {nummer} is vervallen',
            'body' => "Beste {klant},\n\nWe hebben geen betaling ontvangen voor je bestelling {nummer}. De bestelling is daarom vervallen en we leveren de artikelen niet.\n\nWil je ze nog hebben? Open je bestelling en kies Opnieuw bestellen:\n{link}\n\nHeb je intussen al opnieuw besteld, dan hoef je niets te doen. Heb je vragen, antwoord dan op deze mail.",
        ],
    ];

    /**
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function mail(string $kind, string $number, string $name, string $reason, string $link): array
    {
        $values = ['klant' => OrderPaymentReminderText::safeName($name), 'nummer' => $number, 'reden' => trim($reason), 'link' => $link];
        $text = MailTexts::resolve($kind, self::TEXTS[$kind]);

        return ['subject' => MailTemplate::subject($text['subject'], $values), 'paragraphs' => MailTemplate::paragraphs($text['body'], $values)];
    }
}
