<?php

namespace App\Domains\Articles\PumpCurves;

/**
 * Finds the curve of one sub-article in the tables that the reading of a whole series gave (Melding: TAK-0668). Only a row that
 * is surely its own counts: by the name it has in the PDF, and otherwise when the row name stands at the sub-article as one
 * piece, in the same order. The units, the order and the slope of the points are checked as with "Uit PDF lezen";
 * there is no quoted row to compare the numbers with, because the whole answer is that row.
 *
 * @phpstan-import-type CurveProposal from PumpCurveProposals
 */
final class SeriesCurves
{
    /** A voltage, a power or a size: no name of a series. */
    private const string MEASURE = '/^[\d.\/]+(v|w|kw|pk|hp|a|bar|mm|cm|m|hz|l)$/';

    /**
     * @param  array<mixed>  $tables  `tables` of the answer, as in AnthropicArticleSpecReader::tableSchema()
     * @param  array<string, string>  $files  name of each PDF by its key
     * @param  list<string>  $names  how the PDF calls the sub-article, as far as known
     * @param  list<string>  $texts  the name and the option values of the sub-article
     * @param  string  $series  name of the main product and its brand
     * @return CurveProposal|null null when no row, or more than one, can be its own
     */
    public static function of(array $tables, array $files, array $names, array $texts, string $series): ?array
    {
        $rows = self::rows($tables);
        $known = array_map(self::parts(...), $names);
        $own = array_filter($rows, static fn (array $row): bool => in_array(self::parts($row['row']), $known, true));
        if ($own === []) {
            $standing = self::standingAt(array_column($rows, 'row'), [...$texts, ...$names], $series);
            $own = array_filter($rows, static fn (array $row): bool => in_array($row['row'], $standing, true));
        }
        $byName = [];
        foreach ($own as $row) {
            $byName[implode(' ', self::parts($row['row']))][] = $row;
        }
        $pdfs = array_map(static fn (string $key, string $name): array => ['key' => $key, 'name' => $name, 'article' => ''], array_keys($files), $files);
        $found = null;
        foreach ($byName as $curves) {
            $proposal = PumpCurveProposals::from(['curves' => $curves], $pdfs, ['a1'])[0] ?? null;
            // A row that cannot be read may just be the right one.
            if ($proposal === null || ($found !== null && $found['points'] !== $proposal['points'])) {
                return null;
            }
            $found = $found === null || $found['doubt'] === '' ? $proposal : $found;
        }

        return $found;
    }

    /**
     * Whether the PDFs have a pump curve of any pump.
     *
     * @param  array<mixed>  $tables
     */
    public static function any(array $tables): bool
    {
        return self::rows($tables) !== [];
    }

    /**
     * The row names that stand as one piece in one of the texts ("S4 4/9" in "Bronpomp 4/9 M KIT"), without the words that
     * tell no pumps apart. "3-5" is not "5-3", and not the end of "1-3 5" either.
     *
     * @param  list<string>  $names
     * @param  list<string>  $texts
     * @return list<string>
     */
    private static function standingAt(array $names, array $texts, string $series): array
    {
        $words = array_values(array_filter(self::parts($series), self::isWord(...)));
        $left = array_map(static fn (string $name): array => self::without(self::parts($name), $words), $names);
        $shared = count($left) > 1 ? array_filter(array_intersect(...$left), self::isWord(...)) : [];
        // A name that has nothing else keeps those words: "BEST ONE" next to "BEST ONE VOX".
        $shared = array_any($left, static fn (array $parts): bool => array_diff($parts, $shared) === []) ? [] : $shared;
        $common = [...$words, ...$shared];
        $own = array_map(static fn (string $text): array => self::without(self::parts($text), $common), $texts);

        return array_values(array_filter($names, static function (string $name) use ($common, $own): bool {
            $parts = self::without(self::parts($name), $common);
            // One short number alone ("2") also stands in a power or a voltage, so that proves nothing.
            $telling = count($parts) > 1 || preg_match('/^\d{1,2}$/', $parts[0] ?? '2') !== 1;

            return $telling && array_any($own, static fn (array $text): bool => self::isPieceOf($parts, $text));
        }));
    }

    /**
     * @param  list<string>  $piece
     * @param  list<string>  $text
     */
    private static function isPieceOf(array $piece, array $text): bool
    {
        $length = count($piece);
        for ($start = 0; $start + $length <= count($text); $start++) {
            // A loose number right next to it may belong to the type: "3 5" in "1 3 5" is another pump.
            $cut = (ctype_digit($piece[0]) && ctype_digit($text[$start - 1] ?? '')) || (ctype_digit($piece[$length - 1]) && ctype_digit($text[$start + $length] ?? ''));
            if (! $cut && array_slice($text, $start, $length) === $piece) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $parts
     * @param  list<string>  $words
     * @return list<string>
     */
    private static function without(array $parts, array $words): array
    {
        return array_values(array_diff($parts, $words));
    }

    /** A word or a series code ("KIT", "S4"); a type number ("4/9", "3-5") or a measure ("230V") always tells something. */
    private static function isWord(string $part): bool
    {
        return preg_match('/\pL/u', $part) === 1 && ! str_contains($part, '/') && preg_match(self::MEASURE, $part) !== 1;
    }

    /**
     * The parts of a name in small letters, in their order: "S4 - 8 / 9 KIT" is s4, 8/9 and kit. Loose numbers with a
     * dash or a slash between them are one type number, so "3-5" and "3/5" are the same and "3-4 2" does not have a "4-2".
     *
     * @return list<string>
     */
    private static function parts(string $text): array
    {
        $text = str_replace(',', '.', mb_strtolower($text));
        $text = preg_replace('/\s*\/\s*/', '/', preg_replace('/[\x{2010}-\x{2013}]/u', '-', $text) ?? '') ?? '';
        $text = preg_replace_callback('/(?<![\pL\d.\/-])\d+(?:[\/-]\d+)+(?![\pL\d]|[\/-]\d)/u', static fn (array $type): string => str_replace('-', '/', $type[0]), $text) ?? '';
        $parts = preg_split('/[^\pL\d\/.]+/u', $text) ?: [];

        return array_values(array_filter(array_map(static fn (string $part): string => trim($part, './'), $parts), static fn (string $part): bool => $part !== ''));
    }

    /**
     * Each row of the tables as one curve of PumpCurveProposals.
     *
     * @param  array<mixed>  $tables
     * @return list<array<string, mixed>&array{row: string}>
     */
    private static function rows(array $tables): array
    {
        $text = static fn (mixed $of, string $field): string => is_array($of) && is_scalar($of[$field] ?? null) ? trim((string) $of[$field]) : '';
        $rows = [];
        foreach ($tables as $table) {
            $flows = array_map(trim(...), explode(';', trim($text($table, 'flows'), '; ')));
            foreach (is_array($table) && is_array($table['pumps'] ?? null) ? $table['pumps'] : [] as $pump) {
                $heads = array_map(trim(...), explode(';', $text($pump, 'heads')));
                if ($text($pump, 'name') === '') {
                    continue;
                }
                $points = [];
                // Not as many heads as flows: then it is not sure which head belongs to which flow.
                foreach (count($heads) === count($flows) ? $flows : [] as $index => $flow) {
                    if (! in_array($heads[$index], ['', '-'], true)) {
                        $points[] = ['flow' => $flow, 'head' => $heads[$index]];
                    }
                }
                $rows[] = [
                    'article' => 'a1', 'source' => $text($table, 'source'), 'row' => $text($pump, 'name'), 'from' => $text($table, 'from'),
                    'flow_unit' => $text($table, 'flow_unit'), 'head_unit' => $text($table, 'head_unit'), 'flow_row' => implode(' ', $flows), 'head_row' => implode(' ', $heads),
                    'points' => $points, 'certainty' => $text($pump, 'doubt') === '' ? 'zeker' : 'twijfel', 'reason' => $text($pump, 'doubt'),
                ];
            }
        }

        return $rows;
    }
}
