<?php

namespace App\Domains\Articles\PumpCurves;

use App\Domains\Articles\SeriesVariants\MissingVariants;

/**
 * Finds the curve of one sub-article in the tables that the reading of a whole series gave (Melding: TAK-0668). Only a row that
 * is surely its own counts: by the name it has in the PDF, and otherwise when every part of the row name stands at the
 * sub-article. The points go through the same checks as those of "Uit PDF lezen".
 *
 * @phpstan-import-type CurveProposal from PumpCurveProposals
 */
final class SeriesCurves
{
    /**
     * @param  array<mixed>  $tables  `tables` of the answer, as in AnthropicArticleSpecReader::tableSchema()
     * @param  array<string, string>  $files  name of each PDF by its key
     * @param  list<string>  $names  how the PDF calls the sub-article, as far as known
     * @param  string  $text  everything that names the sub-article
     * @param  string  $series  name of the main product and its brand
     * @return CurveProposal|null null when no row, or more than one, can be its own
     */
    public static function of(array $tables, array $files, array $names, string $text, string $series): ?array
    {
        $rows = self::rows($tables);
        $known = array_filter(array_map(self::plain(...), $names));
        $own = array_filter($rows, static fn (array $row): bool => in_array(self::plain($row['row']), $known, true));
        if ($own === []) {
            $standing = MissingVariants::standingAt(array_column($rows, 'row'), $text, $series);
            $own = array_filter($rows, static fn (array $row): bool => in_array($row['row'], $standing, true));
        }
        $byName = [];
        foreach ($own as $row) {
            $byName[self::plain($row['row'])][] = $row;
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

    private static function plain(string $name): string
    {
        return (string) preg_replace('/[^a-z0-9\/]+/', '', mb_strtolower($name));
    }
}
