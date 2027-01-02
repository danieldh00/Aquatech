<?php

namespace App\Domains\Purchasing\Parcels;

/**
 * The carriers a track & trace link can be of, and the API that tells where their parcels are (Melding: TAK-0649). Without an
 * API staff set the status by hand: DPD and BRT offer none for who only has a number, and we never read a website.
 */
final class Carriers
{
    /** DHL eCommerce in the Netherlands: without a key. */
    public const string DHL_ECOMMERCE = 'dhl-ecommerce';

    /** The other DHL companies: with the free key of DHL. */
    public const string DHL_UNIFIED = 'dhl-unified';

    /** @var array<string, array{name: string, api: string}> */
    public const array ALL = [
        'dhl' => ['name' => 'DHL', 'api' => self::DHL_UNIFIED],
        'dhl-express' => ['name' => 'DHL Express', 'api' => self::DHL_UNIFIED],
        'dhl-de' => ['name' => 'DHL Paket (Duitsland)', 'api' => self::DHL_UNIFIED],
        'dhl-nl' => ['name' => 'DHL eCommerce (Nederland)', 'api' => self::DHL_ECOMMERCE],
        'dhl-es' => ['name' => 'DHL Parcel (Spanje)', 'api' => self::DHL_UNIFIED],
        'dpd' => ['name' => 'DPD', 'api' => ''],
        'dpd-de' => ['name' => 'DPD (Duitsland)', 'api' => ''],
        'dpd-nl' => ['name' => 'DPD (Nederland)', 'api' => ''],
        'dpd-be' => ['name' => 'DPD (België)', 'api' => ''],
        'brt' => ['name' => 'BRT (DPD Italië)', 'api' => ''],
        'gls' => ['name' => 'GLS', 'api' => ''],
        'gls-it' => ['name' => 'GLS (Italië)', 'api' => ''],
        'gls-de' => ['name' => 'GLS (Duitsland)', 'api' => ''],
        'gls-nl' => ['name' => 'GLS (Nederland)', 'api' => ''],
        'ups' => ['name' => 'UPS', 'api' => ''],
        'fedex' => ['name' => 'FedEx', 'api' => ''],
        'tnt' => ['name' => 'TNT', 'api' => ''],
        'postnl' => ['name' => 'PostNL', 'api' => ''],
        'poste' => ['name' => 'Poste Italiane', 'api' => ''],
        'sda' => ['name' => 'SDA (Italië)', 'api' => ''],
    ];

    /** Host (or its end) to carrier; the first match counts, so the country comes before the group. */
    private const array HOSTS = [
        'dhlparcel.nl' => 'dhl-nl', 'dhlecommerce.nl' => 'dhl-nl', 'dhlparcel.es' => 'dhl-es', 'dhl.de' => 'dhl-de', 'mydhl.express.dhl' => 'dhl-express', 'express.dhl' => 'dhl-express',
        'dhl.com' => 'dhl', 'dhl.it' => 'dhl', 'dhl.nl' => 'dhl', 'dhl.es' => 'dhl', 'dhl.fr' => 'dhl', 'dhl.be' => 'dhl',
        'brt.it' => 'brt', 'mybrt.it' => 'brt', 'bartolini.it' => 'brt', 'dpd.de' => 'dpd', 'dpd.nl' => 'dpd-nl', 'dpd.be' => 'dpd-be', 'dpd.com' => 'dpd', 'dpdgroup.com' => 'dpd',
        'gls-italy.com' => 'gls-it', 'gls-pakete.de' => 'gls-de', 'gls-netherlands.com' => 'gls-nl', 'gls-group.eu' => 'gls', 'gls-group.com' => 'gls',
        'ups.com' => 'ups', 'fedex.com' => 'fedex', 'tnt.com' => 'tnt', 'tnt.it' => 'tnt', 'postnl.nl' => 'postnl', 'postnl.post' => 'postnl', 'sda.it' => 'sda', 'poste.it' => 'poste',
    ];

    /** The carrier of a host name, or '' when it is not known. */
    public static function ofHost(string $host): string
    {
        foreach (self::HOSTS as $known => $carrier) {
            if ($host === $known || str_ends_with($host, '.'.$known)) {
                return $carrier;
            }
        }

        return '';
    }

    public static function name(string $key): string
    {
        return self::ALL[$key]['name'] ?? '';
    }

    /** The API that follows this carrier, or '' when only staff can. */
    public static function api(string $key): string
    {
        return self::ALL[$key]['api'] ?? '';
    }

    /**
     * @return list<string> the carriers of one API
     */
    public static function of(string $api): array
    {
        return array_keys(array_filter(self::ALL, static fn (array $carrier): bool => $carrier['api'] === $api));
    }

    /** The carrier a number can only be of, or ''. */
    public static function ofNumber(string $number): string
    {
        return match (true) {
            preg_match('/^(?:JVGL|JJD000090|3S[A-Z]{3}\d{8,10}$)/', $number) === 1 => 'dhl-nl',
            preg_match('/^(?:JJD0003|003404)/', $number) === 1 => 'dhl-de',
            preg_match('/^(?:JD01|JJD01)/', $number) === 1 => 'dhl',
            preg_match('/^3S[A-Z]{4}\d+$/', $number) === 1 => 'postnl',
            preg_match('/^1Z[A-Z0-9]{16}$/', $number) === 1 => 'ups',
            default => '',
        };
    }
}
