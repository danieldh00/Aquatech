<?php

namespace App\Domains\Articles\Transfer;

use App\Domains\Team\SensitiveData;
use App\Models\User;

/**
 * The outcome of checking an article file: per row new, changed, unchanged or wrong, with what would change.
 * Nothing is written until the same file is sent again with `apply`.
 *
 * @phpstan-type Change array{field: string, label: string, from: string, to: string}
 * @phpstan-type ImportTarget array{id: string, code: string, name: string, group: bool, archived: bool, cost_price_cents: int|null}
 * @phpstan-type ImportRow array{line: int, status: string, code: string, name: string, problems: list<string>, changes: list<string>, existing: ImportTarget|null, input: array<string, mixed>, aliases: list<string>, keywords: string|null, shipping_class: array{id: string|null, auto: bool}|null, extras?: array<string, string>, fields?: bool, suppliers?: array<string, array<string, bool|int|string|null>>, sheet?: string}
 */
final class ArticleImportPlan
{
    public const string NEW = 'nieuw';

    public const string CHANGED = 'wijzigt';

    public const string UNCHANGED = 'ongewijzigd';

    public const string WRONG = 'fout';

    /** At most this many rows on the screen; the counts are about all of them. */
    public const int PREVIEW_ROWS = 500;

    /**
     * @param  list<string>  $unknown  headings of the file that no field recognises
     * @param  list<ImportRow>  $rows
     * @param  int  $start  how many rows of the file come before these
     */
    public function __construct(public array $unknown, public array $rows, public int $start = 0) {}

    /**
     * A change as one text. Thousands of rows with a dozen changes each do not fit in memory as arrays.
     *
     * @param  Change  $change
     */
    public static function packed(array $change): string
    {
        return json_encode([$change['field'], $change['label'], $change['from'], $change['to']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * @return Change
     */
    private static function unpacked(string $change): array
    {
        /** @var array{string, string, string, string} $parts */
        $parts = json_decode($change, true, 2, JSON_THROW_ON_ERROR);

        return array_combine(['field', 'label', 'from', 'to'], $parts);
    }

    /** The rest of the file, when the rows before it were handled by an earlier request. The order only depends on the file. */
    public function from(int $start): self
    {
        return new self($this->unknown, array_slice($this->rows, $start), $start);
    }

    /**
     * @return array{nieuw: int, wijzigt: int, ongewijzigd: int, fout: int}
     */
    public function counts(): array
    {
        $counts = ['nieuw' => 0, 'wijzigt' => 0, 'ongewijzigd' => 0, 'fout' => 0];
        foreach ($this->rows as $row) {
            match ($row['status']) {
                self::NEW => $counts['nieuw']++,
                self::CHANGED => $counts['wijzigt']++,
                self::UNCHANGED => $counts['ongewijzigd']++,
                default => $counts['fout']++,
            };
        }

        return $counts;
    }

    /**
     * What the screen shows: no models and no internal plan. Of a large file the wrong rows come first and the unchanged ones
     * stay out.
     *
     * @return array{unknown: list<string>, counts: array<string, int>, hidden: int, rows: list<array<string, mixed>>}
     */
    public function preview(?User $viewer = null): array
    {
        $hidden = SensitiveData::hides(SensitiveData::PURCHASE, $viewer) ? ArticleImport::PRICE_FIELDS : [];
        $shown = $this->rows;
        if (count($shown) > self::PREVIEW_ROWS) {
            $shown = array_filter($shown, static fn (array $row): bool => $row['status'] !== self::UNCHANGED);
            usort($shown, static fn (array $left, array $right): int => [$left['status'] !== self::WRONG, $left['line']] <=> [$right['status'] !== self::WRONG, $right['line']]);
            $shown = array_slice($shown, 0, self::PREVIEW_ROWS);
        } else {
            usort($shown, static fn (array $left, array $right): int => [$left['sheet'] ?? '', $left['line']] <=> [$right['sheet'] ?? '', $right['line']]);
        }
        $rows = [];
        foreach ($shown as $row) {
            $rows[] = [
                'line' => $row['line'], 'status' => $row['status'], 'code' => $row['code'], 'name' => $row['name'], 'sheet' => $row['sheet'] ?? '',
                'problems' => $row['problems'], 'changes' => array_values(array_filter(array_map(self::unpacked(...), $row['changes']), static fn (array $change): bool => ! in_array($change['field'], $hidden, true))),
            ];
        }

        return ['unknown' => $this->unknown, 'counts' => $this->counts(), 'hidden' => count($this->rows) - count($rows), 'rows' => $rows];
    }
}
