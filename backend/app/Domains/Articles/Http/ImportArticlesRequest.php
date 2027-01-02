<?php

namespace App\Domains\Articles\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * An Excel file with articles (multipart). `apply` false only checks the file; true writes the good rows, and
 * refuses a file with wrong rows unless `skip_errors` says to leave those out.
 */
final class ImportArticlesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            // The content is checked by the reader (a real .xlsx), not the name or MIME type the browser sends.
            'file' => ['required', 'file', 'max:10240'],
            'apply' => ['nullable', 'boolean'],
            'skip_errors' => ['nullable', 'boolean'],
            // Where a large file goes on: `next` of the previous answer.
            'from' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function applying(): bool
    {
        return $this->boolean('apply');
    }

    public function skippingErrors(): bool
    {
        return $this->boolean('skip_errors');
    }

    public function from(): int
    {
        return $this->integer('from');
    }

    public function bytes(): string
    {
        $file = $this->file('file');

        return $file === null || is_array($file) ? '' : (string) file_get_contents($file->getRealPath());
    }
}
