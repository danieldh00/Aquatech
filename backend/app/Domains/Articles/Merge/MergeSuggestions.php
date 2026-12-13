<?php

namespace App\Domains\Articles\Merge;

use Illuminate\Support\Str;

/**
 * Proposals to put loose articles together in one article group: articles that differ only in a size (or colour) in
 * the name, for example "PE-buis 16 mm", "PE-buis 20 mm" and "PE-buis 25 mm". Pure functions, no database.
 */
final class MergeSuggestions
{
    /** Units that follow a number and then form the size together ("16 mm"). */
    private const array MEASURE_UNITS = ['mm', 'cm', 'm', 'meter', 'l', 'ltr', 'liter', 'kg', 'g', 'gr', 'bar', 'inch', 'mtr', 'cm²', 'm²', 'm2', 'ml', 'w', 'v', 'volt', 'watt', 'lit'];

    /** Colours that count as the option "Kleur" when an article has no size. */
    private const array COLOURS = ['zwart', 'wit', 'grijs', 'antraciet', 'blauw', 'groen', 'rood', 'geel', 'bruin', 'oranje', 'naturel', 'transparant', 'zilver', 'goud'];

    /** At most this many proposals at once. */
    public const int MAX_GROUPS = 50;

    /** At most this many articles in one proposal (the maximum number of values of an option). */
    public const int MAX_GROUP_SIZE = 30;

    /**
     * Whether a word is a number or size without unit (16, 1/2", 20x2, Ø32, 2,5).
     */
    private static function isMeasureWord(string $word): bool
    {
        return preg_match('/^[ø⌀]?\d+([.,\/x×]\d+)*(["”″\']|mm|cm|m|l|ltr|kg|g|bar|v|w|inch)?$/iu', $word) === 1;
    }

    /**
     * "50x25x50 mm" and "50×25×50 mm" become "50 × 25 × 50 mm".
     */
    public static function formatMeasure(string $value): string
    {
        return (string) preg_replace('/(\d)\s*[x×]\s*(?=[ø⌀]?\d)/iu', '$1 × ', $value);
    }

    /**
     * Splits a name in the fixed base and the part that differs per article.
     *
     * @return array{kind: string, base: string, baseKey: string, value: string}|null null without size or colour or when nothing is left
     */
    public static function splitName(string $name): ?array
    {
        $joined = (string) preg_replace('/(\d(?:["”″\']|mm|cm)?)\s+[x×]\s+(?=[ø⌀]?\d)/iu', '$1×', $name);
        $words = array_values(array_filter(preg_split('/\s+/u', trim($joined)) ?: [], static fn (string $word): bool => $word !== ''));
        $measure = [];
        $rest = [];
        for ($index = 0; $index < count($words); $index++) {
            $word = $words[$index];
            $next = isset($words[$index + 1]) ? Str::lower($words[$index + 1]) : '';
            if (self::isMeasureWord($word)) {
                if (preg_match('/^[ø⌀]?\d+([.,\/x×]\d+)*$/u', $word) === 1 && in_array($next, self::MEASURE_UNITS, true)) {
                    $measure[] = $word.' '.$words[$index + 1];
                    $index++;
                } else {
                    $measure[] = $word;
                }
            } else {
                $rest[] = $word;
            }
        }
        if ($measure !== [] && $rest !== []) {
            $base = implode(' ', $rest);

            return ['kind' => 'Maat', 'base' => $base, 'baseKey' => Str::lower($base), 'value' => self::formatMeasure(implode(' ', $measure))];
        }
        $colours = array_values(array_filter($words, static fn (string $word): bool => in_array(Str::lower($word), self::COLOURS, true)));
        $others = array_values(array_filter($words, static fn (string $word): bool => ! in_array(Str::lower($word), self::COLOURS, true)));
        if (count($colours) === 1 && $others !== []) {
            $base = implode(' ', $others);

            return ['kind' => 'Kleur', 'base' => $base, 'baseKey' => Str::lower($base), 'value' => Str::ucfirst(Str::lower($colours[0]))];
        }

        return null;
    }

    /**
     * The common start of article codes without separators at the end; empty without a start of two characters.
     *
     * @param  list<string>  $codes
     */
    public static function commonCodePrefix(array $codes): string
    {
        if ($codes === []) {
            return '';
        }
        $prefix = $codes[0];
        foreach ($codes as $code) {
            $length = 0;
            while ($length < strlen($prefix) && $length < strlen($code) && $prefix[$length] === $code[$length]) {
                $length++;
            }
            $prefix = substr($prefix, 0, $length);
        }
        $prefix = rtrim($prefix, '-_. /+');

        return strlen($prefix) >= 2 ? $prefix : '';
    }

    /**
     * Groups of loose articles that can be one article group: the same name apart from the size (or colour) and the
     * same unit, VAT and revenue group (a sub-article follows those of the group). Articles whose value occurs twice
     * stay out.
     *
     * @param  list<array{id: string, code: string, name: string, unit: string, vat_rate: int, revenue_group: string}>  $items
     * @param  array<string, true>  $takenCodes  lower case codes in use
     * @return list<array{attribute_name: string, name: string, code: string, items: list<array{id: string, code: string, name: string, value: string}>}>
     */
    public static function suggest(array $items, array $takenCodes = []): array
    {
        $buckets = [];
        foreach ($items as $item) {
            $split = self::splitName($item['name']);
            if ($split === null) {
                continue;
            }
            $key = implode('|', [$split['kind'], $item['unit'], $item['vat_rate'], $item['revenue_group'], $split['baseKey']]);
            $buckets[$key]['split'] = $split;
            $buckets[$key]['members'][] = ['item' => $item, 'value' => $split['value']];
        }
        $groups = [];
        foreach ($buckets as $bucket) {
            $counts = [];
            foreach ($bucket['members'] as $member) {
                $key = Str::lower($member['value']);
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
            $usable = array_slice(array_values(array_filter($bucket['members'], static fn (array $member): bool => $counts[Str::lower($member['value'])] === 1)), 0, self::MAX_GROUP_SIZE);
            if (count($usable) < 2) {
                continue;
            }
            usort($usable, static fn (array $left, array $right): int => strnatcasecmp($left['value'], $right['value']));
            $split = $bucket['split'];
            $base = self::codeFromName($split['base']);
            $wanted = self::commonCodePrefix(array_map(static fn (array $member): string => $member['item']['code'], $usable));
            $wanted = $wanted !== '' ? $wanted : ($base !== '' ? $base : 'GROEP');
            $code = $wanted;
            for ($suffix = 2; isset($takenCodes[Str::lower($code)]); $suffix++) {
                $code = $wanted.'-'.$suffix;
            }
            $groups[] = [
                'attribute_name' => $split['kind'],
                'name' => $split['base'],
                'code' => $code,
                'items' => array_map(static fn (array $member): array => [
                    'id' => $member['item']['id'], 'code' => $member['item']['code'], 'name' => $member['item']['name'], 'value' => $member['value'],
                ], $usable),
            ];
        }
        usort($groups, static fn (array $left, array $right): int => count($right['items']) <=> count($left['items']) ?: strcasecmp($left['name'], $right['name']));

        return array_slice($groups, 0, self::MAX_GROUPS);
    }

    /**
     * A piece of article code out of a name: capitals and digits with hyphens.
     */
    private static function codeFromName(string $text): string
    {
        $ascii = Str::upper(Str::ascii($text));

        return substr(trim((string) preg_replace('/[^A-Z0-9]+/', '-', $ascii), '-'), 0, 30);
    }
}
