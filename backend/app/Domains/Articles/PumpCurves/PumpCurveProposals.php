<?php

namespace App\Domains\Articles\PumpCurves;

use App\Domains\Articles\Specs\ArticleSpecReader;
use App\Domains\Articles\Specs\SpecUnit;

/**
 * Turns the answer of the AI into proposals for the block "Pompcurve" (Melding: TAK-0637): only articles and files that
 * were asked, converted here to m³ per hour and metres, and every number must stand in the quoted rows of the table. What
 * needs a look gets a reason in `doubt`: points from a drawn graph always do. Nothing is stored.
 *
 * @phpstan-import-type SpecFile from ArticleSpecReader
 * @phpstan-import-type Point from PumpCurves
 *
 * @phpstan-type CurveProposal array{article: string, status: string, points: list<Point>, source: string, row: string, doubt: string}
 */
final class PumpCurveProposals
{
    public const string FOUND = 'found';

    /** The PDF has curves, but not clear which one belongs to this article: left empty. */
    public const string ROW_UNKNOWN = 'row_unknown';

    /**
     * @param  array<mixed>  $answer  ['curves' => [...]] as in AnthropicArticleSpecReader::curveSchema()
     * @param  list<SpecFile>  $files
     * @param  list<string>  $articles  the keys that were asked
     * @return list<CurveProposal> at most one per article, with the keys of the question
     */
    public static function from(array $answer, array $files, array $articles): array
    {
        $files = array_column($files, null, 'key');
        $byArticle = [];
        foreach (is_array($answer['curves'] ?? null) ? $answer['curves'] : [] as $curve) {
            $file = is_array($curve) ? $files[self::text($curve, 'source')] ?? null : null;
            if (! is_array($curve) || $file === null) {
                continue;
            }
            $article = self::text($curve, 'article');
            // A PDF of one variant says nothing about another one.
            if (! in_array($article, $articles, true) || ($file['article'] !== '' && $file['article'] !== $article)) {
                continue;
            }
            $proposal = self::proposal($curve, $article, $file['name']);
            if ($proposal !== null) {
                $byArticle[$article][] = $proposal;
            }
        }

        return array_values(array_map(self::best(...), $byArticle));
    }

    /**
     * @param  array<mixed>  $curve
     * @return CurveProposal|null null when there are no usable points
     */
    private static function proposal(array $curve, string $article, string $source): ?array
    {
        $base = ['article' => $article, 'status' => self::FOUND, 'points' => [], 'source' => $source, 'row' => mb_substr(self::text($curve, 'row'), 0, 120), 'doubt' => ''];
        if (self::text($curve, 'certainty') === 'rij_onbekend') {
            return [...$base, 'status' => self::ROW_UNKNOWN];
        }
        $points = [];
        $isQuoted = true;
        $contradicts = false;
        $quotes = ['flow' => self::numbers(self::text($curve, 'flow_row')), 'head' => self::numbers(self::text($curve, 'head_row'))];
        foreach (is_array($curve['points'] ?? null) ? $curve['points'] : [] as $raw) {
            $point = [];
            foreach (['flow' => 'm3/h', 'head' => 'm'] as $field => $unit) {
                $amount = is_array($raw) ? str_replace(',', '.', self::text($raw, $field)) : '';
                $value = is_numeric($amount) && (float) $amount >= 0 ? SpecUnit::convert((float) $amount, self::text($curve, $field.'_unit'), $unit) : null;
                // One unreadable number or unit makes the whole curve unreliable.
                if ($value === null || $value > PumpCurves::MAX_VALUE) {
                    return null;
                }
                $isQuoted = $isQuoted && in_array((float) $amount, $quotes[$field], false);
                $point[$field] = round($value, 3);
            }
            /** @var Point $point */
            $key = (string) $point['flow'];
            $contradicts = $contradicts || (isset($points[$key]) && $points[$key]['head'] !== $point['head']);
            $points[$key] ??= $point;
        }
        $points = array_values($points);
        usort($points, static fn (array $left, array $right): int => $left['flow'] <=> $right['flow']);
        if (count($points) < PumpCurves::MIN_POINTS || count($points) > PumpCurves::MAX_POINTS) {
            return null;
        }

        return [...$base, 'points' => $points, 'doubt' => match (true) {
            self::text($curve, 'from') !== 'tabel' => 'Afgelezen uit een getekende grafiek: de waarden zijn niet zeker.',
            self::text($curve, 'certainty') !== 'zeker' => mb_substr(self::text($curve, 'reason'), 0, 200) ?: 'De PDF is niet duidelijk.',
            ! $isQuoted => 'Niet elk getal staat zo in de tabel van de PDF.',
            $contradicts => 'Bij dezelfde capaciteit staan verschillende opvoerhoogten. Controleer of de kolommen kloppen.',
            self::rises($points) => 'De opvoerhoogte loopt ergens op bij meer water. Controleer of de kolommen kloppen.',
            default => '',
        }];
    }

    /**
     * The proposal to show: points before a remark, sure before doubt. Other points for the same article make it a doubt.
     *
     * @param  non-empty-list<CurveProposal>  $proposals
     * @return CurveProposal
     */
    private static function best(array $proposals): array
    {
        usort($proposals, static fn (array $left, array $right): int => [$left['status'] === self::FOUND ? 0 : 1, $left['doubt'] === '' ? 0 : 1]
            <=> [$right['status'] === self::FOUND ? 0 : 1, $right['doubt'] === '' ? 0 : 1]);
        $best = $proposals[0];
        foreach ($proposals as $other) {
            if ($best['doubt'] === '' && $other['status'] === self::FOUND && $other['points'] !== $best['points']) {
                $best['doubt'] = 'Er staan ook andere punten voor deze pomp in '.$other['source'].($other['row'] === '' ? '.' : ' ('.$other['row'].').');
            }
        }

        return $best;
    }

    /** @param list<Point> $points */
    private static function rises(array $points): bool
    {
        for ($index = 1; $index < count($points); $index++) {
            if ($points[$index]['head'] > $points[$index - 1]['head']) {
                return true;
            }
        }

        return false;
    }

    /**
     * The numbers in a quoted row: "1,8" and "1.8" are the same, and "1.800" can be both 1.8 and 1800.
     *
     * @return list<float>
     */
    private static function numbers(string $row): array
    {
        preg_match_all('/\d+(?:[.,]\d+)?/', $row, $found);
        $numbers = [];
        foreach ($found[0] as $number) {
            $numbers[] = (float) str_replace(',', '.', $number);
            if (preg_match('/^[1-9]\d{0,2}[.,]\d{3}$/', $number) === 1) {
                $numbers[] = (float) str_replace(['.', ','], '', $number);
            }
        }

        return $numbers;
    }

    /** @param array<mixed> $from */
    private static function text(array $from, string $field): string
    {
        $value = $from[$field] ?? null;

        return is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : (is_int($value) || is_float($value) ? (string) $value : '');
    }
}
