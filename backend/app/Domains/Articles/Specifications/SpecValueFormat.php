<?php

namespace App\Domains\Articles\Specifications;

/**
 * Reads typed or pasted specification values and shows stored ones (Melding: TAK-0160). Stored form: a list of texts;
 * a number is a plain decimal with a point ("0.37", "7200"), yes/no is "ja" or "nee", a choice is the choice exactly as
 * the attribute lists it, a range is two numbers, the lowest first, or one (TAK-0640). Shown form (product page, grid,
 * Excel): Dutch decimals with a comma and the unit.
 *
 * @phpstan-type Attribute array{type: string, unit: string, choices: list<string>, multiple: bool}
 */
final class SpecValueFormat
{
    public const int MAX_TEXT = 200;

    /** Separator of several values in one cell (Excel and the grid). */
    public const string SEPARATOR = ';';

    /**
     * The stored values for a typed or pasted entry. An empty entry is an empty list (no value).
     *
     * @param  Attribute  $attribute
     * @param  string|list<string>|int|float|bool|null  $raw
     * @return array{values?: list<string>, error?: string} `error` is a key in lang/nl/articles.php
     */
    public static function parse(array $attribute, string|array|int|float|bool|null $raw): array
    {
        $parts = self::parts($raw);
        if ($parts === []) {
            return ['values' => []];
        }
        if ($attribute['type'] === SpecAttribute::CHOICE) {
            return self::choices($attribute, $parts);
        }
        if ($attribute['type'] === SpecAttribute::RANGE) {
            if (! is_array($raw)) {
                return self::typedRange($parts, $attribute['unit']);
            }
            // A list is the stored form, where a point is always a decimal point.
            $stored = str_replace('.', ',', $parts);

            return count($stored) > 2 ? ['error' => 'spec_not_a_range'] : self::range($stored[0], $stored[1] ?? null, $attribute['unit']);
        }
        if (count($parts) > 1) {
            return ['error' => 'spec_one_value'];
        }
        $part = $parts[0];

        return match ($attribute['type']) {
            SpecAttribute::NUMBER => ($number = self::number($part, $attribute['unit'])) === null ? ['error' => 'spec_not_a_number'] : ['values' => [$number]],
            SpecAttribute::YES_NO => ($answer = self::yesNo($part)) === null ? ['error' => 'spec_not_yes_no'] : ['values' => [$answer]],
            default => mb_strlen($part) > self::MAX_TEXT ? ['error' => 'spec_text_too_long'] : ['values' => [$part]],
        };
    }

    /**
     * The values as one line for people: "0,37 kW", "Beregeningspomp, Centrifugaalpomp", "Ja". Empty without values.
     *
     * @param  Attribute  $attribute
     * @param  list<string>  $values
     */
    public static function display(array $attribute, array $values, string $separator = ', '): string
    {
        if ($values === []) {
            return '';
        }

        return match ($attribute['type']) {
            SpecAttribute::NUMBER => trim(self::dutch($values[0]).' '.$attribute['unit']),
            SpecAttribute::RANGE => trim(implode(self::between($values, ' - '), array_map(self::dutch(...), $values)).' '.$attribute['unit']),
            SpecAttribute::YES_NO => $values[0] === 'ja' ? 'Ja' : 'Nee',
            default => implode($separator, $values),
        };
    }

    /**
     * The values as an Excel cell: a number stays a number, a range is a text as typed ("1800-5400"), several choices are joined with ";".
     *
     * @param  Attribute  $attribute
     * @param  list<string>  $values
     */
    public static function cell(array $attribute, array $values): string|float|null
    {
        if ($values === []) {
            return null;
        }
        if ($attribute['type'] === SpecAttribute::NUMBER) {
            return (float) $values[0];
        }
        if ($attribute['type'] === SpecAttribute::RANGE) {
            return str_replace('.', ',', implode(self::between($values, '-'), $values));
        }

        return $attribute['type'] === SpecAttribute::YES_NO ? $values[0] : implode(self::SEPARATOR.' ', $values);
    }

    /**
     * A stored number in Dutch: comma for decimals, a point between thousands ("7.200", "0,37").
     */
    public static function dutch(string $number): string
    {
        $negative = str_starts_with($number, '-');
        $plain = ltrim($number, '-');
        [$whole, $fraction] = array_pad(explode('.', $plain, 2), 2, '');
        $grouped = strrev(implode('.', str_split(strrev($whole), 3)));

        return ($negative ? '-' : '').$grouped.($fraction === '' ? '' : ','.$fraction);
    }

    /**
     * The separate entries of a raw value: a list as it is, a text split on ";".
     *
     * @param  string|list<string>|int|float|bool|null  $raw
     * @return list<string>
     */
    private static function parts(string|array|int|float|bool|null $raw): array
    {
        if ($raw === null) {
            return [];
        }
        if (is_bool($raw)) {
            return [$raw ? 'ja' : 'nee'];
        }
        $list = is_array($raw) ? $raw : explode(self::SEPARATOR, (string) $raw);
        $parts = [];
        foreach ($list as $part) {
            $text = trim(preg_replace('/\s+/u', ' ', (string) $part) ?? '');
            if ($text !== '' && ! in_array($text, $parts, true)) {
                $parts[] = $text;
            }
        }

        return $parts;
    }

    /**
     * @param  Attribute  $attribute
     * @param  list<string>  $parts
     * @return array{values?: list<string>, error?: string}
     */
    private static function choices(array $attribute, array $parts): array
    {
        if (! $attribute['multiple'] && count($parts) > 1) {
            return ['error' => 'spec_one_value'];
        }
        $values = [];
        foreach ($parts as $part) {
            $match = self::matchChoice($attribute['choices'], $part);
            if ($match === null) {
                return ['error' => 'spec_not_a_choice'];
            }
            if (! in_array($match, $values, true)) {
                $values[] = $match;
            }
        }

        return ['values' => $values];
    }

    /**
     * The listed choice that matches a typed one: equal without case and spaces, and inch marks typed as " match ″.
     *
     * @param  list<string>  $choices
     */
    private static function matchChoice(array $choices, string $typed): ?string
    {
        $key = self::choiceKey($typed);
        foreach ($choices as $choice) {
            if (self::choiceKey($choice) === $key) {
                return $choice;
            }
        }

        return null;
    }

    private static function choiceKey(string $text): string
    {
        return mb_strtolower(str_replace(['″', '”', "''", ' '], ['"', '"', '"', ''], $text));
    }

    /**
     * A typed number as stored: "0,37", "0.37", "7.200", "7200 l/u" (the unit of the attribute may follow).
     */
    private static function number(string $text, string $unit): ?string
    {
        $plain = trim($text);
        if ($unit !== '' && str_ends_with(mb_strtolower($plain), mb_strtolower($unit))) {
            $plain = trim(mb_substr($plain, 0, mb_strlen($plain) - mb_strlen($unit)));
        }
        $plain = str_replace(' ', '', $plain);
        if (str_contains($plain, ',')) {
            $plain = str_replace(['.', ','], ['', '.'], $plain);
        } elseif (preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+$/', $plain) === 1) {
            $plain = str_replace('.', '', $plain);
        }
        if (preg_match('/^-?\d{1,12}(\.\d{1,6})?$/', $plain) !== 1) {
            return null;
        }
        // Without needless zeros: "0.370" is "0.37", "5.0" is "5".
        if (str_contains($plain, '.')) {
            $plain = rtrim(rtrim($plain, '0'), '.');
        }
        $negative = str_starts_with($plain, '-');
        $plain = ltrim(ltrim($plain, '-'), '0');
        $plain = $plain === '' || str_starts_with($plain, '.') ? '0'.$plain : $plain;

        return $negative && $plain !== '0' ? '-'.$plain : $plain;
    }

    /**
     * What stands between two numbers: "tot" when one is negative, because "-10--5" is hard to read.
     *
     * @param  list<string>  $values
     */
    private static function between(array $values, string $dash): string
    {
        return array_any($values, static fn (string $value): bool => str_starts_with($value, '-')) ? ' tot ' : $dash;
    }

    /**
     * A typed range: "1800-5400", "1800 - 5400 l/u", "-10 tot 40" or one number.
     *
     * @param  non-empty-list<string>  $parts
     * @return array{values?: list<string>, error?: string}
     */
    private static function typedRange(array $parts, string $unit): array
    {
        $text = str_replace(['−', '–', '—'], '-', $parts[0]);
        $number = '(-?\s?\d(?:[\d.,]|\s(?=\d{3}(?!\d)))*)'.($unit === '' ? '' : '(?:\s*'.preg_quote($unit, '/').')?');
        if (count($parts) > 1 || preg_match('/^'.$number.'(?:\s*(?:-|tot|t\/m)\s*'.$number.')?$/iu', $text, $match) !== 1) {
            return ['error' => 'spec_not_a_range'];
        }

        return self::range($match[1], $match[2] ?? null, $unit);
    }

    /**
     * @return array{values?: list<string>, error?: string}
     */
    private static function range(string $from, ?string $to, string $unit): array
    {
        $low = self::number($from, $unit);
        $high = $to === null ? $low : self::number($to, $unit);
        if ($low === null || $high === null) {
            return ['error' => 'spec_not_a_range'];
        }
        if ((float) $low > (float) $high) {
            return ['error' => 'spec_range_order'];
        }

        return ['values' => $low === $high ? [$low] : [$low, $high]];
    }

    private static function yesNo(string $text): ?string
    {
        return match (mb_strtolower($text)) {
            'ja', 'j', 'yes', 'y', '1', 'true', 'waar' => 'ja',
            'nee', 'n', 'no', '0', 'false', 'onwaar' => 'nee',
            default => null,
        };
    }
}
