<?php

namespace App\Domains\Push;

/**
 * The kinds of push notification (Melding: TAK-0146). A kind follows the module it is about (Beheer > Modules), the
 * right the screen it opens needs, and the user's own choice (Meldingen in the app).
 */
enum PushTopic: string
{
    case WorkOrders = 'werkorders';
    case Attention = 'aandacht';
    case ServiceRequests = 'meldingen';
    case CustomerNotes = 'klantnotities';
    /** Melding: TAK-0626. */
    case Inquiries = 'aanvragen';
    /** Melding: TAK-0665. */
    case NewInquiries = 'aanvragen-nieuw';
    /** The test notification a user sends to their own phones; not a choice in the list. */
    case Test = 'test';

    /**
     * The kinds a user can switch on or off.
     *
     * @return list<self>
     */
    public static function choices(): array
    {
        return [self::WorkOrders, self::Attention, self::ServiceRequests, self::CustomerNotes, self::NewInquiries, self::Inquiries];
    }

    public function label(): string
    {
        return match ($this) {
            self::WorkOrders => 'Werkorder voor mij ingepland of verzet',
            self::Attention => 'Nieuw bij Aandacht nodig (inkoop)',
            self::ServiceRequests => 'Nieuwe melding van een klant',
            self::CustomerNotes => 'Klantnotitie voor mij',
            self::NewInquiries => 'Nieuwe aanvraag via de website, webshop of mail',
            self::Inquiries => 'Klant antwoordt op mijn aanvraag',
            self::Test => 'Proefmelding',
        };
    }

    /**
     * The modules this kind is about; all of them must be on (next to `pwa-push`).
     *
     * @return list<string>
     */
    public function modules(): array
    {
        return match ($this) {
            self::WorkOrders => ['werkorders'],
            self::Attention => ['voorraad'],
            self::ServiceRequests => ['meldingen'],
            self::CustomerNotes => ['pwa-klantnotities'],
            self::NewInquiries, self::Inquiries, self::Test => [],
        };
    }

    /**
     * The rights the user needs for this kind: of what the notification is about, and of the screen it opens.
     *
     * @return list<string>
     */
    public function rights(): array
    {
        return match ($this) {
            self::WorkOrders => ['mobiel.werkorders'],
            self::Attention => ['mobiel.inkoop'],
            self::ServiceRequests => ['werkorders.inzien'],
            self::CustomerNotes => ['mobiel.klanten'],
            self::NewInquiries => ['klanten.bewerken', 'mobiel.klanten'],
            self::Inquiries => ['klanten.inzien'],
            self::Test => ['mobiel.app'],
        };
    }
}
