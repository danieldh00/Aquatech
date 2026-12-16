<?php

namespace App\Domains\Webshop\ShippingClasses;

use App\Domains\Settings\Settings;

/**
 * The postcodes of the Wadden Islands (Melding: TAK-0080, ADR 0152): ranges of four-digit Dutch postcodes that the
 * administrator can change (setting `shippingIslands`). A delivery address in a range gets the island rule of the
 * shipping classes in the cart.
 *
 * @phpstan-type Island array{name: string, from: int, to: int}
 */
final class IslandPostcodes
{
    public const string KEY = 'shippingIslands';

    public const int MAX_RANGES = 40;

    /** The islands and their postcode ranges (checked against the postcode book, 2026). */
    private const array DEFAULTS = [
        ['name' => 'Texel', 'from' => 1791, 'to' => 1797],
        ['name' => 'Vlieland', 'from' => 8899, 'to' => 8899],
        ['name' => 'Terschelling', 'from' => 8881, 'to' => 8897],
        ['name' => 'Ameland', 'from' => 9161, 'to' => 9164],
        ['name' => 'Schiermonnikoog', 'from' => 9166, 'to' => 9166],
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * The stored ranges, or the standard islands.
     *
     * @return list<Island>
     */
    public function ranges(): array
    {
        return $this->settings->isStored(self::KEY) ? self::clean($this->settings->array(self::KEY)) : self::DEFAULTS;
    }

    /**
     * Stores the ranges (cleaned) and returns them.
     *
     * @param  array<mixed>  $ranges
     * @return list<Island>
     */
    public function save(array $ranges): array
    {
        $clean = self::clean($ranges);
        $this->settings->set(self::KEY, $clean);

        return $clean;
    }

    /**
     * The island of a Dutch postcode ("1791 AB", "1791ab"), or null when it is no island or no postcode.
     *
     * @param  list<Island>  $ranges
     */
    public static function islandOf(?string $postcode, array $ranges): ?string
    {
        if ($postcode === null || preg_match('/^\s*(\d{4})/', $postcode, $match) !== 1) {
            return null;
        }
        $number = (int) $match[1];
        foreach ($ranges as $range) {
            if ($number >= $range['from'] && $number <= $range['to']) {
                return $range['name'];
            }
        }

        return null;
    }

    /**
     * Ranges with a name and two four-digit numbers, `to` at least `from`, at most MAX_RANGES.
     *
     * @param  array<mixed>  $raw
     * @return list<Island>
     */
    public static function clean(array $raw): array
    {
        $ranges = [];
        foreach (array_slice(array_values($raw), 0, self::MAX_RANGES) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            // Validation lets "1791" through as an integer; read numeric text as a number.
            $from = filter_var($entry['from'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
            $to = filter_var($entry['to'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE) ?? $from;
            $name = is_string($entry['name'] ?? null) ? mb_substr(trim($entry['name']), 0, 60) : '';
            if (! is_int($from) || ! is_int($to) || $from < 1000 || $to > 9999 || $to < $from || $name === '') {
                continue;
            }
            $ranges[] = ['name' => $name, 'from' => $from, 'to' => $to];
        }

        return $ranges;
    }
}
