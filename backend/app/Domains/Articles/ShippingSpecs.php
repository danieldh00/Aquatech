<?php

namespace App\Domains\Articles;

/**
 * Shipping data of an article (Melding: TAK-0035): per unit (the base unit or a packaging) a shape with the measures
 * that fit it, so a shipment can be proposed and checked. A box, bag or piece has length x width x height; a roll has
 * an outer diameter, inner diameter and height (a smaller roll can go inside a bigger one). Measures in whole
 * millimetres, weight in grams. The base unit's weight is articles.weight_grams.
 *
 * Fallback: a sub-article without data of its own uses its article group; a packaging without data gets factor x
 * the weight of the base unit and no measures.
 *
 * @phpstan-type Spec array{packaging_code: string|null, shape: string, length_mm: int|null, width_mm: int|null, height_mm: int|null, outer_diameter_mm: int|null, inner_diameter_mm: int|null, weight_grams: int|null}
 * @phpstan-type ResolvedSpec array{packaging_code: string|null, shape: string, length_mm: int|null, width_mm: int|null, height_mm: int|null, outer_diameter_mm: int|null, inner_diameter_mm: int|null, weight_grams: int|null, source: string}
 */
final class ShippingSpecs
{
    public const string PIECE = 'stuk';

    public const string BOX = 'doos';

    public const string BAG = 'zak';

    public const string ROLL = 'rol';

    /** Every shape; a roll is measured with diameters, the rest with length x width x height. */
    public const array SHAPES = [self::PIECE, self::BOX, self::BAG, self::ROLL];

    /** Largest measure (10 m) and weight (5000 kg) that is accepted. */
    public const int MAX_MM = 10000;

    public const int MAX_GRAMS = 5000000;

    /** Base unit plus at most ten packagings. */
    public const int MAX_ENTRIES = 11;

    /** The fields with measures. */
    private const array MEASURES = ['length_mm', 'width_mm', 'height_mm', 'outer_diameter_mm', 'inner_diameter_mm'];

    /**
     * Validation rules for a list under `$field`.
     *
     * @return array<string, list<mixed>>
     */
    public static function validation(string $field): array
    {
        $measure = ['nullable', 'integer', 'min:1', 'max:'.self::MAX_MM];

        return [
            $field => ['present', 'array', 'max:'.self::MAX_ENTRIES],
            $field.'.*' => ['array:packaging_code,shape,length_mm,width_mm,height_mm,outer_diameter_mm,inner_diameter_mm,weight_grams'],
            $field.'.*.packaging_code' => ['nullable', 'string', 'max:40'],
            $field.'.*.shape' => ['required', 'string', 'in:'.implode(',', self::SHAPES)],
            $field.'.*.length_mm' => $measure,
            $field.'.*.width_mm' => $measure,
            $field.'.*.height_mm' => $measure,
            $field.'.*.outer_diameter_mm' => $measure,
            $field.'.*.inner_diameter_mm' => $measure,
            $field.'.*.weight_grams' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_GRAMS],
        ];
    }

    /**
     * A clean list: known shapes only, measures that do not fit the shape dropped, one entry per unit (the last wins).
     *
     * @return list<Spec>
     */
    public static function clean(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $byUnit = [];
        foreach ($value as $row) {
            if (! is_array($row) || ! in_array($row['shape'] ?? null, self::SHAPES, true)) {
                continue;
            }
            $code = is_string($row['packaging_code'] ?? null) && trim($row['packaging_code']) !== '' ? strtoupper(trim($row['packaging_code'])) : null;
            $shape = (string) $row['shape'];
            $spec = ['packaging_code' => $code, 'shape' => $shape];
            foreach (self::MEASURES as $measure) {
                $round = $shape === self::ROLL ? in_array($measure, ['outer_diameter_mm', 'inner_diameter_mm', 'height_mm'], true) : in_array($measure, ['length_mm', 'width_mm', 'height_mm'], true);
                $spec[$measure] = $round ? self::whole($row[$measure] ?? null, self::MAX_MM) : null;
            }
            if ($shape === self::ROLL && $spec['inner_diameter_mm'] !== null && $spec['outer_diameter_mm'] !== null && $spec['inner_diameter_mm'] >= $spec['outer_diameter_mm']) {
                $spec['inner_diameter_mm'] = null;
            }
            $spec['weight_grams'] = self::whole($row['weight_grams'] ?? null, self::MAX_GRAMS);
            $byUnit[$code ?? ''] = $spec;
        }

        /** @var list<Spec> */
        return array_values($byUnit);
    }

    /**
     * The data an article stores itself for one unit (null = base unit), with the base weight from the article.
     *
     * @return Spec|null
     */
    public static function own(Article $article, ?string $packagingCode = null): ?array
    {
        $code = $packagingCode === null ? null : strtoupper($packagingCode);
        foreach (self::clean($article->shipping_specs ?? []) as $spec) {
            if ($spec['packaging_code'] === $code) {
                if ($code === null) {
                    $spec['weight_grams'] = $article->weight_grams;
                }

                return $spec;
            }
        }

        return null;
    }

    /**
     * The data that applies for one unit, following the fallbacks. Null when nothing is known at all.
     *
     * @return ResolvedSpec|null
     */
    public static function resolve(Article $article, ?string $packagingCode = null): ?array
    {
        $own = self::own($article, $packagingCode);
        if ($own !== null) {
            return [...$own, 'source' => 'eigen'];
        }
        if ($packagingCode === null) {
            $group = $article->group_id !== null ? $article->articleGroup : null;
            $fromGroup = $group instanceof Article ? self::own($group) : null;
            if ($fromGroup !== null) {
                return [...$fromGroup, 'weight_grams' => $article->weight_grams ?? $fromGroup['weight_grams'], 'source' => 'artikelgroep'];
            }

            return $article->weight_grams === null ? null : [...self::blank(null), 'weight_grams' => $article->weight_grams, 'source' => 'gewicht'];
        }
        $packaging = $article->packagings->first(fn (ArticlePackaging $row): bool => strtoupper($row->code) === strtoupper($packagingCode));
        $base = self::resolve($article);
        if (! $packaging instanceof ArticlePackaging || $base === null || $base['weight_grams'] === null) {
            return null;
        }

        return [...self::blank(strtoupper($packagingCode)), 'shape' => self::BOX, 'weight_grams' => $base['weight_grams'] * $packaging->factor, 'source' => 'berekend'];
    }

    /**
     * The outer box of a unit in millimetres, longest side first; a roll is its diameter twice and its height. Null
     * when a measure is missing.
     *
     * @param  array{shape: string, length_mm: int|null, width_mm: int|null, height_mm: int|null, outer_diameter_mm: int|null}  $spec
     * @return array{0: int, 1: int, 2: int}|null
     */
    public static function box(array $spec): ?array
    {
        $sides = $spec['shape'] === self::ROLL
            ? [$spec['outer_diameter_mm'], $spec['outer_diameter_mm'], $spec['height_mm']]
            : [$spec['length_mm'], $spec['width_mm'], $spec['height_mm']];
        if (in_array(null, $sides, true)) {
            return null;
        }
        rsort($sides);

        /** @var array{0: int, 1: int, 2: int} */
        return $sides;
    }

    /**
     * An entry without measures.
     *
     * @return Spec
     */
    private static function blank(?string $code): array
    {
        return ['packaging_code' => $code, 'shape' => self::PIECE, 'length_mm' => null, 'width_mm' => null, 'height_mm' => null, 'outer_diameter_mm' => null, 'inner_diameter_mm' => null, 'weight_grams' => null];
    }

    /** A whole number from 1 up to `$max`, otherwise null. */
    private static function whole(mixed $value, int $max): ?int
    {
        return is_int($value) && $value >= 1 && $value <= $max ? $value : null;
    }
}
