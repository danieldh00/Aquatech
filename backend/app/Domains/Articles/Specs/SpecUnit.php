<?php

namespace App\Domains\Articles\Specs;

/**
 * Converts a measured value between the units of data sheets and of the attributes (Melding: TAK-0631), so the
 * calculation is ours and not that of the AI. Units it does not know, or of another kind, give null.
 */
final class SpecUnit
{
    /** Kind => normalised spelling => how many base units one is. */
    private const array UNITS = [
        'flow' => ['l/h' => 1, 'l/min' => 60, 'l/s' => 3600, 'm3/h' => 1000, 'm3/min' => 60_000, 'm3/s' => 3_600_000],
        'length' => ['mm' => 1, 'cm' => 10, 'dm' => 100, 'm' => 1000, 'km' => 1_000_000, 'inch' => 25.4],
        'pressure' => ['bar' => 1, 'mbar' => 0.001, 'kpa' => 0.01, 'mpa' => 10, 'pa' => 0.00001, 'psi' => 0.0689476],
        'power' => ['w' => 1, 'kw' => 1000, 'pk' => 735.49875, 'hp' => 745.69987],
        'weight' => ['g' => 1, 'kg' => 1000],
        'volume' => ['ml' => 0.001, 'cl' => 0.01, 'l' => 1, 'm3' => 1000],
        'voltage' => ['mv' => 0.001, 'v' => 1, 'kv' => 1000],
        'current' => ['ma' => 0.001, 'a' => 1],
        'speed' => ['rpm' => 1],
        'frequency' => ['hz' => 1],
        'temperature' => ['°c' => 1],
        'capacitor' => ['uf' => 1],
        'share' => ['%' => 1],
    ];

    /** Other spellings of a whole unit or of one side of the slash. */
    private const array SPELLINGS = [
        'liter' => 'l', 'liters' => 'l', 'litre' => 'l', 'litres' => 'l', 'lt' => 'l', 'm³' => 'm3', 'm^3' => 'm3', 'mc' => 'm3', 'kubieke meter' => 'm3', 'kuub' => 'm3',
        'uur' => 'h', 'u' => 'h', 'hr' => 'h', 'hour' => 'h', 'hours' => 'h', 'minuut' => 'min', 'minute' => 'min', 'minuten' => 'min', 'seconde' => 's', 'sec' => 's',
        'meter' => 'm', 'meters' => 'm', 'mtr' => 'm', 'metre' => 'm', 'metres' => 'm', 'mwk' => 'm', 'mm.' => 'mm', 'millimeter' => 'mm', 'centimeter' => 'cm', 'kilometer' => 'km',
        '"' => 'inch', '″' => 'inch', "''" => 'inch', 'in' => 'inch', 'duim' => 'inch', 'watt' => 'w', 'kilowatt' => 'kw', 'ampere' => 'a', 'ampère' => 'a', 'amp' => 'a', 'volt' => 'v',
        'gram' => 'g', 'kilo' => 'kg', 'kilogram' => 'kg', 'hertz' => 'hz', 'tpm' => 'rpm', 'omw/min' => 'rpm', '1/min' => 'rpm', 'min-1' => 'rpm', 'min⁻¹' => 'rpm', 'r/min' => 'rpm',
        'c' => '°c', '℃' => '°c', 'graden' => '°c', 'graden celsius' => '°c', 'µf' => 'uf', 'μf' => 'uf', 'cv' => 'pk', 'ps' => 'pk', 'procent' => '%', 'lpm' => 'l/min', 'lph' => 'l/h',
    ];

    /** The value in the other unit, rounded to four figures when it is not a whole number; null when it cannot be converted. */
    public static function convert(float $amount, string $from, string $to): ?float
    {
        $from = self::normal($from);
        $to = self::normal($to);
        if ($from === $to) {
            return $amount;
        }
        foreach (self::UNITS as $units) {
            if (isset($units[$from], $units[$to])) {
                $value = $amount * $units[$from] / $units[$to];
                if ($value === 0.0) {
                    return $value;
                }

                return abs($value - round($value)) < 0.000001 ? round($value) : round($value, max(0, 3 - (int) floor(log10(abs($value)))));
            }
        }

        return null;
    }

    private static function normal(string $unit): string
    {
        $unit = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $unit)));
        $unit = (string) preg_replace('#\s*(?:/|\bper\b)\s*#u', '/', $unit);
        $unit = self::SPELLINGS[$unit] ?? $unit;

        return implode('/', array_map(static fn (string $part): string => self::SPELLINGS[$part] ?? $part, $unit === '1/min' ? [$unit] : explode('/', $unit)));
    }
}
