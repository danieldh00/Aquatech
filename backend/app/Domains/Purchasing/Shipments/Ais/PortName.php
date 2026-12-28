<?php

namespace App\Domains\Purchasing\Shipments\Ais;

use Illuminate\Support\Str;

/**
 * Compares the destination a crew typed in AIS ("NLRTM", "NL RTM", "CNSHA>NLRTM", "ROTTERDAM") with the discharge port
 * of a shipment, typed as a name or as a UN/LOCODE. A destination that is not recognised is no match: the planned
 * transit time is then the better guess (Melding: TAK-0532).
 */
final class PortName
{
    /** UN/LOCODE to the names of the ports in this trade, in capitals without spaces. */
    private const array NAMES = [
        'NLRTM' => ['ROTTERDAM', 'MAASVLAKTE', 'EUROPOORT', 'EUROPORT'],
        'NLAMS' => ['AMSTERDAM'],
        'NLMOE' => ['MOERDIJK'],
        'NLVLI' => ['VLISSINGEN', 'FLUSHING'],
        'BEANR' => ['ANTWERPEN', 'ANTWERP', 'ANVERS'],
        'BEZEE' => ['ZEEBRUGGE'],
        'DEHAM' => ['HAMBURG'],
        'DEBRV' => ['BREMERHAVEN'],
        'DEWVN' => ['WILHELMSHAVEN'],
        'FRLEH' => ['LEHAVRE'],
        'GBFXT' => ['FELIXSTOWE'],
        'GBSOU' => ['SOUTHAMPTON'],
        'GBLGP' => ['LONDONGATEWAY'],
    ];

    /** True when the ship is heading for this port. Without a port or destination there is nothing to compare: false. */
    public static function matches(string $destination, string $port): bool
    {
        // "From>to": only the last part is where the ship is going.
        $parts = preg_split('/[>=]+/', $destination) ?: [];
        $destination = self::clean((string) end($parts));
        $port = self::clean($port);
        if (strlen($destination) < 3 || strlen($port) < 3) {
            return false;
        }

        return self::code($destination) === self::code($port) || str_starts_with($destination, $port);
    }

    /** The UN/LOCODE of a known port, else the cleaned text itself. */
    private static function code(string $text): string
    {
        foreach (self::NAMES as $code => $names) {
            // "NLRTM", "NLRTMMV2" (with the terminal behind it), "RTM" or a name anywhere in the text ("PORTOFROTTERDAM").
            if (str_starts_with($text, $code) || $text === substr($code, 2) || Str::contains($text, $names)) {
                return $code;
            }
        }

        return $text;
    }

    private static function clean(string $text): string
    {
        return preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii($text))) ?? '';
    }
}
