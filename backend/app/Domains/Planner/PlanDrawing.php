<?php

namespace App\Domains\Planner;

/**
 * The drawing of a stored plan as plain geometry in metres (Melding: TAK-0366): the areas, the points such as the valve box
 * and the heads with their sector. No names, addresses, notes or background photo, so it may go to the customer.
 *
 * @phpstan-type Drawing array{areas: list<array{type: string, points: list<array{float, float}>}>, elements: list<array{kind: string, x: float, y: float}>, heads: list<array{nr: int, x: float, y: float, r: float, arc: float, start: float}>}
 */
final class PlanDrawing
{
    private const int MAX_AREAS = 200;

    private const int MAX_POINTS = 400;

    private const int MAX_HEADS = 1000;

    /**
     * @param  array<string, mixed>  $data  the stored plan
     * @return Drawing|null null when nothing was drawn
     */
    public static function of(array $data): ?array
    {
        $areas = [];
        foreach (self::rows($data['areas'] ?? null, self::MAX_AREAS) as $area) {
            $points = [];
            foreach (self::rows($area['pts'] ?? null, self::MAX_POINTS) as $point) {
                $place = self::place($point);
                if ($place !== null) {
                    $points[] = $place;
                }
            }
            if (count($points) >= 3) {
                $areas[] = ['type' => self::word($area['type'] ?? null), 'points' => $points];
            }
        }
        $elements = [];
        foreach (self::rows($data['elements'] ?? null, self::MAX_AREAS) as $element) {
            $place = self::place($element);
            if ($place !== null) {
                $elements[] = ['kind' => self::word($element['kind'] ?? $element['type'] ?? null), 'x' => $place[0], 'y' => $place[1]];
            }
        }
        $heads = [];
        foreach (self::rows($data['sprinklers'] ?? null, self::MAX_HEADS) as $index => $head) {
            $place = self::place($head);
            if ($place !== null) {
                // A strip nozzle has no sector: it is drawn as a point.
                $strip = ($head['type'] ?? null) === 'strip';
                $heads[] = [
                    'nr' => $index + 1, 'x' => $place[0], 'y' => $place[1], 'r' => $strip ? 0.0 : self::number($head['r'] ?? null) ?? 0.0,
                    'arc' => self::number($head['arc'] ?? null) ?? 0.0, 'start' => self::number($head['start'] ?? null) ?? 0.0,
                ];
            }
        }

        return $areas === [] && $heads === [] ? null : ['areas' => $areas, 'elements' => $elements, 'heads' => $heads];
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function rows(mixed $value, int $max): array
    {
        return is_array($value) ? array_slice(array_values(array_filter($value, is_array(...))), 0, $max) : [];
    }

    /**
     * @param  array<array-key, mixed>  $point
     * @return array{float, float}|null
     */
    private static function place(array $point): ?array
    {
        $x = self::number($point['x'] ?? null);
        $y = self::number($point['y'] ?? null);

        return $x === null || $y === null ? null : [$x, $y];
    }

    private static function number(mixed $value): ?float
    {
        return is_int($value) || is_float($value) ? round((float) $value, 2) : null;
    }

    /** A kind from the plan as one plain word: it is only used to choose a colour or a label. */
    private static function word(mixed $value): string
    {
        return is_string($value) && preg_match('/^[a-z]{1,20}$/', $value) === 1 ? $value : 'overig';
    }
}
