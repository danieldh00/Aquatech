<?php

namespace App\Domains\Webshop\ShippingClasses;

use App\Domains\Articles\ShippingSpecs;

/**
 * The automatic shipping class of one unit (Melding: TAK-0153, ADR 0152): the first class from light to heavy whose
 * filled-in limits (weight, girth, length) the unit fits. Girth = L + 2 x W + 2 x H with L the longest side; a roll
 * counts as outer diameter x outer diameter x height. A class without any limit (like "Alleen afhalen") is never
 * chosen automatically. When nothing fits, the heaviest class with limits applies and the unit is flagged. Pure: the
 * caller gives the classes and the unit's data.
 *
 * @phpstan-import-type ClassRow from ShippingClasses
 *
 * @phpstan-type Unit array{shape: string, length_mm: int|null, width_mm: int|null, height_mm: int|null, outer_diameter_mm: int|null, weight_grams: int|null}
 * @phpstan-type Measured array{weight_grams: int, length_mm: int, girth_mm: int}
 * @phpstan-type Pick array{class_id: string|null, reason: string, flagged: bool}
 */
final class AutoClass
{
    /**
     * Weight, longest side and girth of a unit; null when the weight or a measure is missing.
     *
     * @param  Unit|null  $unit
     * @return Measured|null
     */
    public static function measure(?array $unit): ?array
    {
        if ($unit === null || $unit['weight_grams'] === null) {
            return null;
        }
        $sides = ShippingSpecs::box($unit);
        if ($sides === null) {
            return null;
        }

        return ['weight_grams' => $unit['weight_grams'], 'length_mm' => $sides[0], 'girth_mm' => $sides[0] + 2 * $sides[1] + 2 * $sides[2]];
    }

    /**
     * The girth of a unit, for showing next to its measures (null when a measure is missing).
     *
     * @param  Unit|null  $unit
     */
    public static function girthOf(?array $unit): ?int
    {
        $sides = $unit === null ? null : ShippingSpecs::box($unit);

        return $sides === null ? null : $sides[0] + 2 * $sides[1] + 2 * $sides[2];
    }

    /**
     * Whether any class has a limit; without one the automatic choice does nothing.
     *
     * @param  list<ClassRow>  $classes
     */
    public static function active(array $classes): bool
    {
        foreach ($classes as $class) {
            if (self::limited($class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The class for a measured unit, with the reason in plain words. Null class when no class has limits.
     *
     * @param  Measured  $measured
     * @param  list<ClassRow>  $classes  in order, light to heavy
     * @return Pick
     */
    public static function pick(array $measured, array $classes): array
    {
        $previous = null;
        $last = null;
        foreach ($classes as $class) {
            if (! self::limited($class)) {
                continue;
            }
            $tooBig = self::firstExceeded($measured, $class);
            if ($tooBig === null) {
                return ['class_id' => $class['id'], 'reason' => $previous === null ? 'automatisch' : 'automatisch: '.$previous, 'flagged' => false];
            }
            $previous = $tooBig;
            $last = $class;
        }
        if ($last === null) {
            return ['class_id' => null, 'reason' => 'geen klasse met grenzen', 'flagged' => false];
        }

        return ['class_id' => $last['id'], 'reason' => 'past in geen klasse: '.$previous.'; zwaarste klasse gekozen', 'flagged' => true];
    }

    /**
     * @param  ClassRow  $class
     */
    private static function limited(array $class): bool
    {
        return $class['max_weight_grams'] !== null || $class['max_girth_mm'] !== null || $class['max_length_mm'] !== null;
    }

    /**
     * The first limit of the class the unit is over, as a phrase ("te zwaar voor Pakket medium (max 31,5 kg)"), or null.
     *
     * @param  Measured  $measured
     * @param  ClassRow  $class
     */
    private static function firstExceeded(array $measured, array $class): ?string
    {
        if ($class['max_weight_grams'] !== null && $measured['weight_grams'] > $class['max_weight_grams']) {
            return 'te zwaar voor '.$class['name'].' (max '.self::number($class['max_weight_grams'] / 1000).' kg)';
        }
        if ($class['max_girth_mm'] !== null && $measured['girth_mm'] > $class['max_girth_mm']) {
            return 'gordelmaat te groot voor '.$class['name'].' (max '.self::number($class['max_girth_mm'] / 10).' cm)';
        }
        if ($class['max_length_mm'] !== null && $measured['length_mm'] > $class['max_length_mm']) {
            return 'te lang voor '.$class['name'].' (max '.self::number($class['max_length_mm'] / 10).' cm)';
        }

        return null;
    }

    /** A number the Dutch way, without trailing zeros: 31,5 or 150. */
    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, ',', '.'), '0'), ',');
    }
}
