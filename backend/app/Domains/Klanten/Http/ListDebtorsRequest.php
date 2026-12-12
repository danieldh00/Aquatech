<?php

namespace App\Domains\Klanten\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query of the debtor list: search text (name, e-mail or debtor number) and the page.
 */
final class ListDebtorsRequest extends FormRequest
{
    private const int DEFAULT_PER_PAGE = 50;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }

    public function pageNumber(): int
    {
        return max(1, $this->integer('page', 1));
    }

    public function perPage(): int
    {
        return max(1, $this->integer('per_page', self::DEFAULT_PER_PAGE));
    }
}
