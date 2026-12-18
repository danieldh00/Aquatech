<?php

namespace App\Domains\Purchasing\Shipments\Transport\Units;

/**
 * Shipment units of a transport order (Melding: TAK-0035): pallets, colli and envelopes with their measures and
 * weight. Cleans the list, works out the smallest stacking when colli are taped together, and checks each collo
 * against the limits of the carrier's service (girth = longest side + 2 x the other two).
 *
 * @phpstan-type Unit array{kind: string, quantity: int, length_mm: int|null, width_mm: int|null, height_mm: int|null, weight_grams: int|null, contents: string, parts: list<array<string, mixed>>}
 * @phpstan-type Limits array{max_girth_mm: int|null, max_length_mm: int|null, max_weight_grams: int|null, max_pallet_weight_grams: int|null}
 */
final class ShipmentUnits
{
    public const string EURO_PALLET = 'europallet';

    public const string BLOCK_PALLET = 'blokpallet';

    public const string COLLO = 'colli';

    public const string ENVELOPE = 'envelop';

    public const string OTHER = 'anders';

    public const array KINDS = [self::EURO_PALLET, self::BLOCK_PALLET, self::COLLO, self::ENVELOPE, self::OTHER];

    /** Fixed footprint of a pallet in millimetres; the height is entered. */
    public const array PALLET_SIZES = [self::EURO_PALLET => [1200, 800], self::BLOCK_PALLET => [1200, 1000]];

    public const int MAX_UNITS = 60;

    public const int MAX_MM = 10000;

    public const int MAX_GRAMS = 5000000;

    public const int MAX_QUANTITY = 999;

    /** Pieces at most in one merge (the stacking is worked out over every piece). */
    public const int MAX_PIECES = 20;

    /**
     * Validation rules for a list of units under `$field`.
     *
     * @return array<string, list<mixed>>
     */
    public static function validation(string $field): array
    {
        $measure = ['nullable', 'integer', 'min:1', 'max:'.self::MAX_MM];

        return [
            $field => ['present', 'array', 'max:'.self::MAX_UNITS],
            $field.'.*' => ['array:kind,quantity,length_mm,width_mm,height_mm,weight_grams,contents,parts'],
            $field.'.*.kind' => ['required', 'string', 'in:'.implode(',', self::KINDS)],
            $field.'.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
            $field.'.*.length_mm' => $measure,
            $field.'.*.width_mm' => $measure,
            $field.'.*.height_mm' => $measure,
            $field.'.*.weight_grams' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_GRAMS],
            $field.'.*.contents' => ['nullable', 'string', 'max:200'],
            $field.'.*.parts' => ['nullable', 'array', 'max:'.self::MAX_PIECES],
            $field.'.*.parts.*' => ['array:kind,quantity,length_mm,width_mm,height_mm,weight_grams,contents'],
        ];
    }

    /**
     * A clean list: known kinds, whole numbers in range, the pallet footprint filled in, parts kept one level deep.
     *
     * @return list<Unit>
     */
    public static function clean(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $units = [];
        foreach (array_slice($value, 0, self::MAX_UNITS) as $row) {
            $unit = self::cleanOne($row);
            if ($unit === null) {
                continue;
            }
            $parts = [];
            if (is_array($row) && is_array($row['parts'] ?? null)) {
                foreach (array_slice($row['parts'], 0, self::MAX_PIECES) as $part) {
                    $piece = self::cleanOne($part);
                    if ($piece !== null) {
                        unset($piece['parts']);
                        $parts[] = $piece;
                    }
                }
            }
            $unit['parts'] = $parts;
            $units[] = $unit;
        }

        return $units;
    }

    /** Girth of a box in millimetres: the longest side plus twice each of the other two. */
    public static function girth(int $first, int $second, int $third): int
    {
        $sides = [$first, $second, $third];
        rsort($sides);

        return $sides[0] + 2 * $sides[1] + 2 * $sides[2];
    }

    /**
     * The ways to tape pieces together into one collo, smallest girth first. Each piece lies with its sides sorted;
     * the pieces are put together along one of the three directions (smallest sides = flat on each other).
     *
     * @param  list<array{length_mm: int, width_mm: int, height_mm: int}>  $pieces
     * @return list<array{label: string, length_mm: int, width_mm: int, height_mm: int, girth_mm: int}>
     */
    public static function stackings(array $pieces): array
    {
        $sorted = array_map(static function (array $piece): array {
            $sides = [$piece['length_mm'], $piece['width_mm'], $piece['height_mm']];
            rsort($sides);

            return $sides;
        }, $pieces);
        $labels = [2 => 'Op elkaar', 1 => 'Naast elkaar', 0 => 'Achter elkaar'];
        $options = [];
        foreach ($labels as $axis => $label) {
            $box = [0, 0, 0];
            foreach ($sorted as $sides) {
                foreach ([0, 1, 2] as $position) {
                    $box[$position] = $position === $axis ? $box[$position] + $sides[$position] : max($box[$position], $sides[$position]);
                }
            }
            rsort($box);
            $key = implode('x', $box);
            if (isset($options[$key])) {
                continue;
            }
            $options[$key] = ['label' => $label, 'length_mm' => $box[0], 'width_mm' => $box[1], 'height_mm' => $box[2], 'girth_mm' => self::girth(...$box)];
        }
        $list = array_values($options);
        usort($list, static fn (array $left, array $right): int => $left['girth_mm'] <=> $right['girth_mm']);

        return $list;
    }

    /**
     * Problems of the units against the limits of a service, in Dutch, per unit (index from 0). Colli and envelopes
     * are checked on girth, length and weight; pallets only on weight. A limit that is null is not checked.
     *
     * @param  list<Unit>  $units
     * @param  Limits  $limits
     * @return list<array{index: int, message: string, split_into: int|null}>
     */
    public static function check(array $units, array $limits): array
    {
        $problems = [];
        foreach ($units as $index => $unit) {
            $name = ($unit['kind'] === self::EURO_PALLET || $unit['kind'] === self::BLOCK_PALLET ? 'Pallet ' : 'Collo ').($index + 1);
            if (isset(self::PALLET_SIZES[$unit['kind']])) {
                $max = $limits['max_pallet_weight_grams'];
                if ($max !== null && $unit['weight_grams'] !== null && $unit['weight_grams'] > $max) {
                    $problems[] = ['index' => $index, 'message' => $name.': gewicht '.self::kg($unit['weight_grams']).' kg, max '.self::kg($max).' kg.', 'split_into' => (int) ceil($unit['weight_grams'] / $max)];
                }

                continue;
            }
            $split = null;
            $messages = [];
            if ($unit['length_mm'] !== null && $unit['width_mm'] !== null && $unit['height_mm'] !== null) {
                $girth = self::girth($unit['length_mm'], $unit['width_mm'], $unit['height_mm']);
                $longest = max($unit['length_mm'], $unit['width_mm'], $unit['height_mm']);
                if ($limits['max_girth_mm'] !== null && $girth > $limits['max_girth_mm']) {
                    $messages[] = 'gordelmaat '.self::cm($girth).' cm, max '.self::cm($limits['max_girth_mm']).' cm';
                    $split = 2;
                }
                if ($limits['max_length_mm'] !== null && $longest > $limits['max_length_mm']) {
                    $messages[] = 'lengte '.self::cm($longest).' cm, max '.self::cm($limits['max_length_mm']).' cm';
                }
            }
            if ($limits['max_weight_grams'] !== null && $unit['weight_grams'] !== null && $unit['weight_grams'] > $limits['max_weight_grams']) {
                $messages[] = 'gewicht '.self::kg($unit['weight_grams']).' kg, max '.self::kg($limits['max_weight_grams']).' kg';
                $split = max($split ?? 0, (int) ceil($unit['weight_grams'] / $limits['max_weight_grams']));
            }
            if ($messages !== []) {
                $problems[] = ['index' => $index, 'message' => $name.': '.implode(', ', $messages).'.', 'split_into' => $split];
            }
        }

        return $problems;
    }

    /**
     * Limits that check nothing.
     *
     * @return Limits
     */
    public static function noLimits(): array
    {
        return ['max_girth_mm' => null, 'max_length_mm' => null, 'max_weight_grams' => null, 'max_pallet_weight_grams' => null];
    }

    /**
     * One clean unit or null.
     *
     * @return Unit|null
     */
    private static function cleanOne(mixed $row): ?array
    {
        if (! is_array($row) || ! in_array($row['kind'] ?? null, self::KINDS, true)) {
            return null;
        }
        $kind = (string) $row['kind'];
        $unit = [
            'kind' => $kind,
            'quantity' => self::whole($row['quantity'] ?? null, self::MAX_QUANTITY) ?? 1,
            'length_mm' => self::whole($row['length_mm'] ?? null, self::MAX_MM),
            'width_mm' => self::whole($row['width_mm'] ?? null, self::MAX_MM),
            'height_mm' => self::whole($row['height_mm'] ?? null, self::MAX_MM),
            'weight_grams' => self::whole($row['weight_grams'] ?? null, self::MAX_GRAMS),
            'contents' => is_string($row['contents'] ?? null) ? mb_substr(trim($row['contents']), 0, 200) : '',
            'parts' => [],
        ];
        if (isset(self::PALLET_SIZES[$kind])) {
            [$unit['length_mm'], $unit['width_mm']] = self::PALLET_SIZES[$kind];
        }

        return $unit;
    }

    private static function whole(mixed $value, int $max): ?int
    {
        return is_int($value) && $value >= 1 && $value <= $max ? $value : null;
    }

    private static function cm(int $millimetres): string
    {
        return str_replace('.', ',', (string) round($millimetres / 10, 1));
    }

    private static function kg(int $grams): string
    {
        return str_replace('.', ',', (string) round($grams / 1000, 1));
    }
}
