<?php

namespace App\Domains\WorkOrders;

use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;

/**
 * The timesheet (urenstaat) over a period as .xlsx (ADR 0080): the booked hours, the used material and the hours per
 * employee. The same workbook serves the screen and the AI connection. Exports are Excel, never CSV.
 *
 * @phpstan-type Sheet array{name: string, header: list<string>, rows: list<list<scalar|null>>}
 */
final class Timesheet
{
    /** Longest period in days (as in the old app). */
    public const int MAX_DAYS = 400;

    /** Most rows per sheet. */
    public const int MAX_ROWS = 5000;

    public function __construct(private readonly WorkLog $log, private readonly XlsxWriter $writer) {}

    /**
     * Whether the period is valid: both dates as yyyy-mm-dd, from not after to, at most MAX_DAYS days.
     */
    public static function validPeriod(string $from, string $to): bool
    {
        // First the shape: createFromFormat throws on any other text instead of answering false.
        if (WorkOrderData::date($from) === null || WorkOrderData::date($to) === null) {
            return false;
        }
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $from);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $to);

        return $start instanceof CarbonImmutable && $end instanceof CarbonImmutable && $start <= $end && $start->diffInDays($end) < self::MAX_DAYS;
    }

    /**
     * The sheets with a summary. Without a user id, the lines of everyone.
     *
     * @return array{sheets: list<Sheet>, hours: float, hour_lines: int, material_lines: int, truncated: bool}
     */
    public function build(string $from, string $to, ?string $userId): array
    {
        $period = $this->log->period($from, $to, $userId, self::MAX_ROWS + 1);
        $truncated = count($period['hours']) > self::MAX_ROWS || count($period['materials']) > self::MAX_ROWS;
        $hours = array_slice($period['hours'], 0, self::MAX_ROWS);
        $materials = array_slice($period['materials'], 0, self::MAX_ROWS);

        $hourRows = [];
        $perPerson = [];
        $totalMinutes = 0;
        foreach ($hours as $row) {
            $minutes = self::int($row['minutes'] ?? 0);
            $totalMinutes += $minutes;
            $person = self::text($row['user_name'] ?? '');
            $perPerson[$person] = ($perPerson[$person] ?? 0) + $minutes;
            $hourRows[] = [
                self::day($row['work_date'] ?? ''), $person, self::text($row['number'] ?? ''), self::text($row['title'] ?? ''), self::text($row['customer_name'] ?? ''),
                self::text($row['start_time'] ?? ''), self::text($row['end_time'] ?? ''), self::int($row['break_minutes'] ?? 0),
                round($minutes / 60, 2), WorkOrderHour::KINDS[self::text($row['kind'] ?? '')] ?? self::text($row['kind'] ?? ''), self::text($row['note'] ?? ''),
            ];
        }
        $materialRows = [];
        foreach ($materials as $row) {
            $materialRows[] = [
                self::day($row['used_on'] ?? ''), self::text($row['user_name'] ?? ''), self::text($row['number'] ?? ''), self::text($row['customer_name'] ?? ''),
                self::text($row['code'] ?? ''), self::text($row['description'] ?? ''), self::int($row['quantity_hundredths'] ?? 0) / 100,
                self::text($row['unit'] ?? ''), self::text($row['note'] ?? ''),
            ];
        }
        ksort($perPerson, SORT_NATURAL | SORT_FLAG_CASE);
        $personRows = [];
        foreach ($perPerson as $person => $minutes) {
            $personRows[] = [(string) $person, round($minutes / 60, 2)];
        }

        return [
            'sheets' => [
                ['name' => 'Uren', 'header' => ['Datum', 'Medewerker', 'Werkorder', 'Omschrijving', 'Klant', 'Begin', 'Eind', 'Pauze (min)', 'Uren', 'Soort', 'Notitie'], 'rows' => $hourRows],
                ['name' => 'Materiaal', 'header' => ['Datum', 'Medewerker', 'Werkorder', 'Klant', 'Code', 'Omschrijving', 'Aantal', 'Eenheid', 'Notitie'], 'rows' => $materialRows],
                ['name' => 'Per medewerker', 'header' => ['Medewerker', 'Uren'], 'rows' => $personRows],
            ],
            'hours' => round($totalMinutes / 60, 2),
            'hour_lines' => count($hourRows),
            'material_lines' => count($materialRows),
            'truncated' => $truncated,
        ];
    }

    /**
     * The workbook as .xlsx bytes.
     */
    public function workbook(string $from, string $to, ?string $userId): string
    {
        return $this->writer->build($this->build($from, $to, $userId)['sheets']);
    }

    /** A date from the database as dd-mm-jjjj. */
    private static function day(mixed $value): string
    {
        $text = self::text($value);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', substr($text, 0, 10));

        return $date instanceof CarbonImmutable ? $date->format('d-m-Y') : $text;
    }

    /** A database value as text. */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** A database value as whole number. */
    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
