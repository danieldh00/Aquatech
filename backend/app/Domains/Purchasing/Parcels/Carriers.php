<?php

namespace App\Domains\Purchasing\Parcels;

/**
 * The carriers a track & trace link can be of, with their number at 17TRACK (Melding: TAK-0649). Without a number
 * 17TRACK finds the carrier itself.
 */
final class Carriers
{
    /** @var array<string, array{name: string, code: int|null}> */
    public const array ALL = [
        'dhl' => ['name' => 'DHL', 'code' => null],
        'dhl-express' => ['name' => 'DHL Express', 'code' => 100001],
        'dhl-de' => ['name' => 'DHL Paket (Duitsland)', 'code' => 7041],
        'dhl-nl' => ['name' => 'DHL Parcel (Nederland)', 'code' => 100047],
        'dhl-es' => ['name' => 'DHL Parcel (Spanje)', 'code' => 100392],
        'dpd' => ['name' => 'DPD', 'code' => null],
        'dpd-de' => ['name' => 'DPD (Duitsland)', 'code' => 100007],
        'dpd-nl' => ['name' => 'DPD (Nederland)', 'code' => 100811],
        'dpd-be' => ['name' => 'DPD (België)', 'code' => 100321],
        'brt' => ['name' => 'BRT (DPD Italië)', 'code' => 100026],
        'gls' => ['name' => 'GLS', 'code' => 100005],
        'gls-it' => ['name' => 'GLS (Italië)', 'code' => 100024],
        'gls-de' => ['name' => 'GLS (Duitsland)', 'code' => 101070],
        'gls-nl' => ['name' => 'GLS (Nederland)', 'code' => 100384],
        'ups' => ['name' => 'UPS', 'code' => 100002],
        'fedex' => ['name' => 'FedEx', 'code' => 100003],
        'tnt' => ['name' => 'TNT', 'code' => 100004],
        'postnl' => ['name' => 'PostNL', 'code' => 14041],
        'poste' => ['name' => 'Poste Italiane', 'code' => 9071],
        'sda' => ['name' => 'SDA (Italië)', 'code' => 100019],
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

    public static function code(string $key): ?int
    {
        return self::ALL[$key]['code'] ?? null;
    }

    /**
     * @return list<array{key: string, name: string}>
     */
    public static function choices(): array
    {
        return array_map(static fn (string $key): array => ['key' => $key, 'name' => self::ALL[$key]['name']], array_keys(self::ALL));
    }
}
