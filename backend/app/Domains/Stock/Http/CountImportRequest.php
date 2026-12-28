<?php

namespace App\Domains\Stock\Http;

use App\Domains\Stock\CountImport;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A stock count from Excel, as the .xlsx file itself (multipart `file`) or as cell texts per row: code, counted
 * quantity, stock when the list was made, purchase price, purchase date and note.
 * Without apply only the check comes back; with apply the changed articles are booked (skip_errors = book the good
 * articles even when others have errors).
 *
 * @phpstan-import-type ImportRow from CountImport
 */
final class CountImportRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required_without:rows', 'file', 'max:2048'],
            'rows' => ['required_without:file', 'array', 'min:1', 'max:'.CountImport::MAX_ROWS],
            'rows.*' => ['array'],
            'rows.*.code' => ['nullable', 'string', 'max:60'],
            'rows.*.counted' => ['nullable', 'max:40'],
            'rows.*.expected' => ['nullable', 'max:40'],
            'rows.*.cost_price' => ['nullable', 'max:40'],
            'rows.*.date' => ['nullable', 'string', 'max:40'],
            'rows.*.note' => ['nullable', 'string', 'max:300'],
            'apply' => ['nullable', 'boolean'],
            'skip_errors' => ['nullable', 'boolean'],
            'errors_file' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<ImportRow>
     */
    public function rows(): array
    {
        $rows = [];
        $input = $this->input('rows');
        foreach (is_array($input) ? $input : [] as $row) {
            $cells = is_array($row) ? $row : [];
            $rows[] = [
                'code' => self::text($cells['code'] ?? null),
                'counted' => self::text($cells['counted'] ?? null),
                'expected' => self::text($cells['expected'] ?? null),
                'cost_price' => self::text($cells['cost_price'] ?? null),
                'date' => self::text($cells['date'] ?? null),
                'note' => self::text($cells['note'] ?? null),
            ];
        }

        return $rows;
    }

    /** The uploaded Excel file as bytes, or null when the rows came as JSON. */
    public function fileBytes(): ?string
    {
        $file = $this->file('file');

        return $file === null || is_array($file) ? null : (string) file_get_contents($file->getRealPath());
    }

    public function applies(): bool
    {
        return $this->boolean('apply');
    }

    public function skipErrors(): bool
    {
        return $this->boolean('skip_errors');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : '';
    }
}
