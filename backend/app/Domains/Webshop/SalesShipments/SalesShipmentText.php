<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Domains\Purchasing\Mail\PurchaseOrderLanguage;

/**
 * The customer mails about a sales shipment (Melding: TAK-0034), in Dutch and in the style of the other order mails.
 * Never freight, margin or the carrier's name: the customer only gets the date, the window and a tracking link when
 * there is one.
 */
final class SalesShipmentText
{
    /**
     * @param  array{number: string, name: string, moment: string, planned_on: ?string, window: string, place: string, tracking_url: string}  $facts
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function customer(array $facts): array
    {
        $number = $facts['number'];
        $when = self::when($facts['planned_on'], $facts['window'], 'op');
        $moved = self::when($facts['planned_on'], $facts['window'], 'naar');
        $greeting = 'Beste '.($facts['name'] !== '' ? $facts['name'] : 'klant').',';
        $place = $facts['place'] !== '' ? ' op '.$facts['place'] : '';

        return match ($facts['moment']) {
            'ingepland' => [
                'subject' => 'Uw bestelling '.$number.' wordt geleverd',
                'paragraphs' => [$greeting, 'Uw bestelling '.$number.' wordt geleverd'.$when.$place.'.', 'Wijzigt de planning, dan hoort u het direct van ons.'],
            ],
            'datum_gewijzigd' => [
                'subject' => 'De levering van uw bestelling '.$number.' is verplaatst',
                'paragraphs' => [$greeting, 'De levering van uw bestelling '.$number.' is verplaatst'.($moved !== '' ? $moved : ' naar een nieuwe datum').'.'],
            ],
            'onderweg' => [
                'subject' => 'Uw bestelling '.$number.' is onderweg',
                'paragraphs' => array_values(array_filter([
                    $greeting,
                    'Uw bestelling '.$number.' is onderweg.',
                    $facts['tracking_url'] !== '' ? 'Volg uw levering: '.$facts['tracking_url'] : ($when !== '' ? 'Verwachte levering:'.$when.'.' : null),
                ])),
            ],
            default => [
                'subject' => 'Uw bestelling '.$number.' is afgeleverd',
                'paragraphs' => [$greeting, 'Uw bestelling '.$number.' is afgeleverd.'],
            ],
        };
    }

    /** " op 17-12-2026 tussen 08:00 en 12:00" (with the given preposition), or an empty text without a date. */
    private static function when(?string $plannedOn, string $window, string $preposition): string
    {
        if ($plannedOn === null) {
            return '';
        }

        return ' '.$preposition.' '.PurchaseOrderLanguage::day($plannedOn, 'nl').($window !== '' ? ' tussen '.$window : '');
    }
}
