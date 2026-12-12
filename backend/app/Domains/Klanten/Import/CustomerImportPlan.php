<?php

namespace App\Domains\Klanten\Import;

use App\Domains\Klanten\Customer;

/**
 * The outcome of checking a customer file: per row new, changed, unchanged or wrong, with what would change. Nothing
 * is written until the same file is sent again with `apply`.
 */
final class CustomerImportPlan
{
    public const string NEW = 'nieuw';

    public const string CHANGED = 'wijzigt';

    public const string UNCHANGED = 'ongewijzigd';

    public const string WRONG = 'fout';

    /**
     * @param  list<string>  $unknown  headings of the file that no field recognises
     * @param  list<array{line: int, status: string, name: string, email: string, matched_by: string|null, problems: list<string>, changes: list<array{field: string, label: string, from: string, to: string}>, existing: Customer|null, wanted: array<string, mixed>}>  $rows
     */
    public function __construct(public array $unknown, public array $rows) {}

    /**
     * @return array{nieuw: int, wijzigt: int, ongewijzigd: int, fout: int}
     */
    public function counts(): array
    {
        $counts = [self::NEW => 0, self::CHANGED => 0, self::UNCHANGED => 0, self::WRONG => 0];
        foreach ($this->rows as $row) {
            $counts[$row['status']]++;
        }

        return $counts;
    }

    /**
     * What the screen shows: no models and no internal plan.
     *
     * @return array{unknown: list<string>, counts: array<string, int>, rows: list<array<string, mixed>>}
     */
    public function preview(): array
    {
        $rows = [];
        foreach ($this->rows as $row) {
            $rows[] = [
                'line' => $row['line'], 'status' => $row['status'], 'name' => $row['name'], 'email' => $row['email'],
                'matched_by' => $row['matched_by'], 'problems' => $row['problems'], 'changes' => $row['changes'],
            ];
        }

        return ['unknown' => $this->unknown, 'counts' => $this->counts(), 'rows' => $rows];
    }
}
