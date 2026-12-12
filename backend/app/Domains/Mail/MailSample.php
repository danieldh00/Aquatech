<?php

namespace App\Domains\Mail;

/** The sample text of the mail preview and the test mail in Beheer > Mail-opmaak. */
final class MailSample
{
    public const string SUBJECT = 'Offerte OF-2026-0042 van AquaTech Service';

    public const string TEXT = "Beste Jan Jansen,\n\nHierbij ontvangt u onze offerte OF-2026-0042. U kunt de offerte online bekijken en digitaal accorderen via de knop hieronder.\n\nDe offerte is geldig tot 15 januari 2027. De offerte zit ook als pdf in de bijlage.\n\nMet vriendelijke groet,\nAquaTech Service";

    public const string BUTTON = 'Offerte bekijken';
}
