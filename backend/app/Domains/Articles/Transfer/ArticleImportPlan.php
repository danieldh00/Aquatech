<?php

namespace App\Domains\Articles\Transfer;

use App\Domains\Articles\Article;
use App\Domains\Team\SensitiveData;
use App\Models\User;

/**
 * The outcome of checking an article file: per row new, changed, unchanged or wrong, with what would change.
 * Nothing is written until the same file is sent again with `apply`.
 *
 * @phpstan-type ImportRow array{line: int, status: string, code: string, name: string, problems: list<string>, changes: list<array{field: string, label: string, from: string, to: string}>, existing: Article|null, input: array<string, mixed>, aliases: list<string>, keywords: string|null, shipping_class: array{id: string|null, auto: bool}|null}
 */
final class ArticleImportPlan
{
    public const string NEW = 'nieuw';

    public const string CHANGED = 'wijzigt';

    public const string UNCHANGED = 'ongewijzigd';

    public const string WRONG = 'fout';

    /**
     * @param  list<string>  $unknown  headings of the file that no field recognises
     * @param  list<ImportRow>  $rows
     */
    public function __construct(public array $unknown, public array $rows) {}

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
     * What the screen shows: no models and no internal plan.
     *
     * @return array{unknown: list<string>, counts: array<string, int>, rows: list<array<string, mixed>>}
     */
    public function preview(?User $viewer = null): array
    {
        $hidden = SensitiveData::hides(SensitiveData::PURCHASE, $viewer) ? ArticleImport::PRICE_FIELDS : [];
        $rows = [];
        foreach ($this->rows as $row) {
            $rows[] = [
                'line' => $row['line'], 'status' => $row['status'], 'code' => $row['code'], 'name' => $row['name'],
                'problems' => $row['problems'], 'changes' => array_values(array_filter($row['changes'], static fn (array $change): bool => ! in_array($change['field'], $hidden, true))),
            ];
        }

        return ['unknown' => $this->unknown, 'counts' => $this->counts(), 'rows' => $rows];
    }
}
