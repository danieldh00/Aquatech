<?php

namespace App\Domains\Webshop\Accounts;

use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTexts;

/**
 * The texts of the account mails, word for word as the old app sent them (hub/backend/src/webshop/shop-accounts.js
 * `sendLink`, mail types `account_bevestigen`, `account_wachtwoord` and `account_uitnodiging`): confirm the e-mail
 * address, choose a new password, and the customer account that an employee set up.
 * `tests/Unit/Pariteit/WinkelmailsTest.php` holds them to the old output.
 */
final class AccountMailText
{
    public const string VERIFY = 'verify';

    public const string RESET = 'reset';

    public const string INVITE = 'invite';

    /** Per kind the subject and the body of the old mail type. */
    public const array TEMPLATES = [
        self::VERIFY => [
            'subject' => 'Bevestig je e-mailadres',
            'body' => "Beste {klant},\n\nBevestig je e-mailadres voor je account bij de webshop via deze link (hij werkt zeven dagen):\n\n{link}\n\nHeb je geen account aangemaakt? Dan kun je deze mail negeren.",
        ],
        self::RESET => [
            'subject' => 'Nieuw wachtwoord kiezen',
            'body' => "Beste {klant},\n\nJe hebt gevraagd om een nieuw wachtwoord voor je account bij de webshop. Kies een nieuw wachtwoord via deze link (hij werkt één uur en één keer):\n\n{link}\n\nHeb je dit niet zelf gevraagd? Dan kun je deze mail negeren; je wachtwoord blijft zoals het is.",
        ],
        self::INVITE => [
            'subject' => 'Je klantaccount staat klaar',
            'body' => "Beste {klant},\n\nWij hebben namens {bedrijf} een klantaccount voor je klaargezet. Kies een wachtwoord via deze link (hij werkt zeven dagen en één keer); daarna kun je inloggen in de webshop en het klantportaal:\n\n{link}\n\nVerwacht je deze mail niet? Dan kun je hem negeren.",
        ],
    ];

    /**
     * Subject and paragraphs of one account mail.
     *
     * @param  self::VERIFY|self::RESET|self::INVITE  $kind
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function mail(string $kind, string $name, string $company, string $link): array
    {
        $template = MailTexts::resolve('account_'.$kind, self::TEMPLATES[$kind]);
        $values = ['klant' => $name, 'bedrijf' => $company !== '' ? $company : 'ons bedrijf', 'link' => $link];

        return ['subject' => MailTemplate::subject($template['subject'], $values), 'paragraphs' => MailTemplate::paragraphs($template['body'], $values)];
    }
}
