<?php

namespace App\Domains\Dashboard;

/** Reads one column of a query-builder row as plain text or a whole number, so the strict types stay honest. */
final class Cells
{
    public static function text(object $row, string $key): string
    {
        $value = get_object_vars($row)[$key] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    public static function int(object $row, string $key): int
    {
        $value = get_object_vars($row)[$key] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }
}
