<?php

namespace App\Domains\Push;

/**
 * The kinds of push notification (Melding: TAK-0146). Each kind has a switch for the organisation (its module part in
 * Beheer > Modules, plus the modules it works on) and for the user (Meldingen in the app), and the right the screen
 * it opens needs.
 */
enum PushTopic: string
{
    case WorkOrders = 'werkorders';
    case Attention = 'aandacht';
    case ServiceRequests = 'meldingen';
    case CustomerNotes = 'klantnotities';
    /** The test notification a user sends to their own phones; not a choice in the list. */
    case Test = 'test';

    /**
     * The kinds a user can switch on or off.
     *
     * @return list<self>
     */
    public static function choices(): array
    {
        return [self::WorkOrders, self::Attention, self::ServiceRequests, self::CustomerNotes];
    }

    public function label(): string
    {
        return match ($this) {
            self::WorkOrders => 'Werkorder voor mij ingepland of verzet',
            self::Attention => 'Nieuw bij Aandacht nodig (inkoop)',
            self::ServiceRequests => 'Nieuwe melding van een klant',
            self::CustomerNotes => 'Klantnotitie voor mij',
            self::Test => 'Proefmelding',
        };
    }

    /**
     * The modules (and parts) that must all be on.
     *
     * @return list<string>
     */
    public function modules(): array
    {
        return match ($this) {
            self::WorkOrders => ['pwa-push-werkorders', 'pwa-werkbon'],
            self::Attention => ['pwa-push-aandacht', 'pwa-inkoop'],
            self::ServiceRequests => ['pwa-push-meldingen', 'meldingen'],
            self::CustomerNotes => ['pwa-push-klantnotities', 'pwa-klantnotities'],
            self::Test => [],
        };
    }

    /** The right the user needs for this kind (the right of what the notification is about). */
    public function right(): string
    {
        return match ($this) {
            self::WorkOrders => 'mobiel.werkorders',
            self::Attention => 'mobiel.inkoop',
            self::ServiceRequests => 'werkorders.inzien',
            self::CustomerNotes => 'mobiel.klanten',
            self::Test => 'mobiel.app',
        };
    }
}
