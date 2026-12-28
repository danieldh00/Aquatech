<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PriceListImport;
use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\XlsxReader;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * A price list as an Excel file (multipart `file`, .xlsx) or as headers and rows (JSON), optionally with a column choice and a discount for this list;
 * when applying also the lines to leave out and the hand-changed articles to overwrite, the unknown lines to link or
 * add, and the vanished articles to archive (ADR 0127). `effective_on` (Y-m-d) in the future puts the prices aside.
 */
final class PriceListRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required_without:headers', 'file', 'max:5120'],
            'headers' => ['required_without:file', 'array', 'min:1', 'max:100'],
            'headers.*' => ['nullable', 'string', 'max:200'],
            'rows' => ['required_with:headers', 'array', 'min:1', 'max:'.PriceListImport::MAX_ROWS],
            'rows.*' => ['array', 'max:100'],
            'mapping' => ['nullable', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:200'],
            'discount_pct' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
            'file_name' => ['nullable', 'string', 'max:200'],
            'exclude' => ['nullable', 'array', 'max:'.PriceListImport::MAX_ROWS],
            'exclude.*' => ['integer', 'min:1'],
            'overwrite' => ['nullable', 'array', 'max:'.PriceListImport::MAX_ROWS],
            'overwrite.*' => ['integer', 'min:1'],
            'effective_on' => ['nullable', 'date_format:Y-m-d'],
            'links' => ['nullable', 'array', 'max:'.PriceListImport::MAX_ROWS],
            'links.*' => ['array:line,article_id'],
            'links.*.line' => ['required', 'integer', 'min:1', 'distinct'],
            'links.*.article_id' => ['required', 'uuid'],
            'creates' => ['nullable', 'array', 'max:'.PriceListImport::MAX_ROWS],
            'creates.*' => ['integer', 'min:1'],
            'archive' => ['nullable', 'array', 'max:'.PriceListImport::MAX_ROWS],
            'archive.*' => ['uuid'],
        ];
    }

    /**
     * The table of the price list: read from the uploaded Excel file, or taken from the JSON body (line = index + 2,
     * as if the first row holds the headers). `numbers` = the columns of a row that hold a real number, not text.
     *
     * @return array{headers: list<string>, rows: list<array{line: int, cells: list<string|int|float|null>, numbers: list<int>}>}
     *
     * @throws ValidationException when the file is no readable .xlsx
     */
    public function table(XlsxReader $reader): array
    {
        $file = $this->file('file');
        if ($file instanceof UploadedFile) {
            try {
                $table = $reader->read((string) file_get_contents($file->getRealPath()), PriceListImport::MAX_ROWS);
            } catch (SpreadsheetException $exception) {
                throw ValidationException::withMessages(['file' => [$exception->getMessage()]]);
            }

            return [
                'headers' => $table['headers'],
                'rows' => array_map(static fn (array $row): array => [...$row, 'numbers' => $table['numbers'][$row['line']] ?? []], $table['rows']),
            ];
        }

        $headers = array_values(array_map(fn (mixed $header): string => is_string($header) ? $header : '', (array) $this->input('headers', [])));
        $rows = [];
        foreach (array_values((array) $this->input('rows', [])) as $index => $row) {
            $cells = [];
            foreach (is_array($row) ? array_values($row) : [] as $cell) {
                $cells[] = is_string($cell) || is_int($cell) || is_float($cell) ? $cell : null;
            }
            $numbers = array_keys(array_filter($cells, static fn (string|int|float|null $cell): bool => is_int($cell) || is_float($cell)));
            $rows[] = ['line' => $index + 2, 'cells' => $cells, 'numbers' => $numbers];
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * The file name to remember with the list: the uploaded name, else the given one.
     */
    public function fileName(): string
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file->getClientOriginalName() : $this->string('file_name')->toString();
    }

    /**
     * @return array<string, string>|null
     */
    public function mapping(): ?array
    {
        $mapping = $this->input('mapping');
        if (! is_array($mapping)) {
            return null;
        }
        $clean = [];
        foreach ($mapping as $field => $header) {
            if (is_string($field) && is_string($header)) {
                $clean[$field] = $header;
            }
        }

        return $clean;
    }

    public function discountPct(): ?string
    {
        return $this->filled('discount_pct') ? number_format((float) $this->string('discount_pct')->toString(), 2, '.', '') : null;
    }

    /**
     * @return list<int>
     */
    public function lineNumbers(string $field): array
    {
        return array_values(array_map(fn (mixed $line): int => is_numeric($line) ? (int) $line : 0, (array) $this->input($field, [])));
    }

    public function effectiveOn(): ?string
    {
        return $this->filled('effective_on') ? $this->string('effective_on')->toString() : null;
    }

    /**
     * Line number to the chosen article id.
     *
     * @return array<int, string>
     */
    public function links(): array
    {
        $links = [];
        foreach ((array) $this->input('links', []) as $link) {
            if (is_array($link) && is_numeric($link['line'] ?? null) && is_string($link['article_id'] ?? null)) {
                $links[(int) $link['line']] = $link['article_id'];
            }
        }

        return $links;
    }

    /**
     * @return list<string>
     */
    public function archive(): array
    {
        return array_values(array_filter((array) $this->input('archive', []), 'is_string'));
    }
}
