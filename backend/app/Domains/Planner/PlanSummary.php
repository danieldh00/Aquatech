<?php

namespace App\Domains\Planner;

/**
 * Short summary of a plan for lists and the timeline, the same numbers as plan-summary.js of the old application:
 * areas, square metres per kind of area, sprinklers, zones and elements.
 */
final class PlanSummary
{
    /**
     * @param  mixed  $areas  the `areas` of the drawing
     * @return array{areas: int, totalM2: float, m2ByType: array<string, float>, sprinklers: int, zones: int, elements: int}
     */
    public static function of(mixed $areas, int $sprinklers, int $zones, int $elements): array
    {
        $list = is_array($areas) ? array_values($areas) : [];
        $byType = [];
        foreach ($list as $area) {
            $type = is_array($area) && is_string($area['type'] ?? null) ? $area['type'] : 'onbekend';
            $byType[$type] = ($byType[$type] ?? 0.0) + self::polygonArea(is_array($area) ? ($area['pts'] ?? null) : null);
        }
        $byType = array_map(static fn (float $value): float => round($value, 1), $byType);

        return [
            'areas' => count($list),
            'totalM2' => round(array_sum($byType), 1),
            'm2ByType' => $byType,
            'sprinklers' => $sprinklers,
            'zones' => $zones,
            'elements' => $elements,
        ];
    }

    /**
     * Summary of a whole drawing.
     *
     * @param  array<string, mixed>  $data
     * @return array{areas: int, totalM2: float, m2ByType: array<string, float>, sprinklers: int, zones: int, elements: int}
     */
    public static function ofData(array $data): array
    {
        $count = static fn (string $key): int => is_array($data[$key] ?? null) ? count($data[$key]) : 0;

        return self::of($data['areas'] ?? null, $count('sprinklers'), $count('zones'), $count('elements'));
    }

    /** Surface of a polygon in m² (shoelace); fewer than three points is 0. */
    private static function polygonArea(mixed $points): float
    {
        if (! is_array($points) || count($points) < 3) {
            return 0.0;
        }
        $points = array_values($points);
        $double = 0.0;
        $total = count($points);
        for ($i = 0; $i < $total; $i++) {
            $current = $points[$i];
            $next = $points[($i + 1) % $total];
            $double += self::coordinate($current, 'x') * self::coordinate($next, 'y') - self::coordinate($next, 'x') * self::coordinate($current, 'y');
        }

        return abs($double) / 2;
    }

    private static function coordinate(mixed $point, string $axis): float
    {
        $value = is_array($point) ? ($point[$axis] ?? null) : null;

        return is_int($value) || is_float($value) ? (float) $value : 0.0;
    }
}
