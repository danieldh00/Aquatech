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

    /** Link to confirm a new e-mail address from "Mijn profiel" (Melding: TAK-0172), sent to the new address. */
    public const string EMAIL_CHANGE = 'email_change';

    /** Notice to the old address that someone asked to change it (Melding: TAK-0172). */
    public const string EMAIL_CHANGE_NOTICE = 'email_change_notice';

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
        self::EMAIL_CHANGE => [
            'subject' => 'Bevestig je nieuwe e-mailadres',
            'body' => "Beste {klant},\n\nJe wilt het e-mailadres van je account bij de webshop wijzigen naar dit adres. Bevestig dat via deze link (hij werkt 24 uur):\n\n{link}\n\nTot je bevestigt, blijft je oude e-mailadres in gebruik. Heb je dit niet zelf gevraagd? Dan kun je deze mail negeren.",
        ],
        self::EMAIL_CHANGE_NOTICE => [
            'subject' => 'Je e-mailadres wordt gewijzigd',
            'body' => "Beste {klant},\n\nEr is gevraagd om het e-mailadres van je account bij de webshop te wijzigen. We hebben een bevestigingslink naar het nieuwe adres gestuurd; pas na bevestiging verandert het adres.\n\nHeb je dit niet zelf gedaan? Wijzig dan meteen je wachtwoord via Mijn profiel ({link}) en neem contact met ons op.",
        ],
    ];

    /**
     * Subject and paragraphs of one account mail.
     *
     * @param  self::VERIFY|self::RESET|self::INVITE|self::EMAIL_CHANGE|self::EMAIL_CHANGE_NOTICE  $kind
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function mail(string $kind, string $name, string $company, string $link): array
    {
        $template = MailTexts::resolve('account_'.$kind, self::TEMPLATES[$kind]);
        $values = ['klant' => $name, 'bedrijf' => $company !== '' ? $company : 'ons bedrijf', 'link' => $link];

        return ['subject' => MailTemplate::subject($template['subject'], $values), 'paragraphs' => MailTemplate::paragraphs($template['body'], $values)];
    }
}
