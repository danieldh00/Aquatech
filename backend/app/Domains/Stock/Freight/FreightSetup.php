<?php

namespace App\Domains\Stock\Freight;

use Illuminate\Support\Str;

/**
 * The freight setting (Artikelen > Vracht, ADR 0120): the default percentage of the purchase value and the freight
 * units with their loading metres (LDM). Without a stored row the defaults of the old application apply.
 *
 * @phpstan-type FreightUnit array{key: string, label: string, ldm: string}
 * @phpstan-type FreightConfig array{default_pct_bp: int, units: list<FreightUnit>}
 */
final class FreightSetup
{
    public const int DEFAULT_PCT_BP = 300;

    public const int MAX_UNITS = 30;

    /** @var list<FreightUnit> */
    public const array DEFAULT_UNITS = [
        ['key' => 'trailer', 'label' => 'Trailer', 'ldm' => '13.6'],
        ['key' => 'container-40ft', 'label' => '40ft container', 'ldm' => '12'],
        ['key' => 'container-20ft', 'label' => '20ft container', 'ldm' => '5.9'],
        ['key' => 'europallet', 'label' => 'Europallet', 'ldm' => '0.4'],
        ['key' => 'blokpallet', 'label' => 'Blokpallet', 'ldm' => '0.5'],
    ];

    /**
     * @return FreightConfig
     */
    public function config(): array
    {
        $row = FreightSettings::query()->select(['default_pct_bp', 'units'])->first();
        if ($row === null) {
            return ['default_pct_bp' => self::DEFAULT_PCT_BP, 'units' => self::DEFAULT_UNITS];
        }

        return ['default_pct_bp' => $row->default_pct_bp, 'units' => self::cleanUnits($row->units)];
    }

    public function isStored(): bool
    {
        return FreightSettings::query()->exists();
    }

    /**
     * Stores the setting (units already cleaned by cleanUnits).
     *
     * @param  list<FreightUnit>  $units
     */
    public function save(int $defaultPctBp, array $units): void
    {
        FreightSettings::query()->updateOrCreate([], ['default_pct_bp' => max(0, min(10000, $defaultPctBp)), 'units' => self::cleanUnits($units)]);
    }

    /**
     * The setting as the screen shows it.
     *
     * @return array{default_pct: string, units: list<FreightUnit>}
     */
    public function view(): array
    {
        $config = $this->config();

        return ['default_pct' => Percent::format($config['default_pct_bp']), 'units' => $config['units']];
    }

    /**
     * Cleans a list of units as the old application did: label 1-40 characters, LDM above 0 and at most 100 (three
     * decimals), key from the label when missing, double keys and anything else left out, at most 30.
     *
     * @return list<FreightUnit>
     */
    public static function cleanUnits(mixed $units): array
    {
        if (! is_array($units)) {
            return [];
        }
        $units = array_slice(array_values($units), 0, self::MAX_UNITS);
        // Rules point at the key, so a unit keeps the one it has, also after a new name; a new unit never takes it over.
        $taken = [];
        foreach ($units as $unit) {
            $taken[Str::slug(is_array($unit) ? self::text($unit['key'] ?? null, 40) : '')] = true;
        }
        $clean = [];
        $seen = [];
        foreach ($units as $unit) {
            if (! is_array($unit)) {
                continue;
            }
            $label = self::text($unit['label'] ?? null, 40);
            $ldm = self::ldm($unit['ldm'] ?? null);
            $given = Str::slug(self::text($unit['key'] ?? null, 40));
            $key = $given !== '' ? $given : self::freeKey(mb_substr(Str::slug($label), 0, 40), $taken);
            if ($label === '' || $ldm === null || $key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $clean[] = ['key' => $key, 'label' => $label, 'ldm' => $ldm];
        }

        return $clean;
    }

    /**
     * The key of a new unit: from its label, with a number behind it when an existing unit has that key already.
     *
     * @param  array<string, true>  $taken
     */
    private static function freeKey(string $key, array $taken): string
    {
        $free = $key;
        for ($number = 2; $key !== '' && isset($taken[$free]); $number++) {
            $free = mb_substr($key, 0, 36).'-'.$number;
        }

        return $free;
    }

    /** Loading metres as decimal text with at most three decimals; null when not above 0 and at most 100. */
    public static function ldm(mixed $value): ?string
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            return null;
        }
        $number = round((float) str_replace(',', '.', trim((string) $value)), 3);
        if (! is_numeric(str_replace(',', '.', trim((string) $value))) || $number <= 0 || $number > 100) {
            return null;
        }
        $text = rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.');

        return $text;
    }

    private static function text(mixed $value, int $length): string
    {
        if (! is_string($value)) {
            return '';
        }

        return mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]/u', ' ', $value)), 0, $length);
    }
}
