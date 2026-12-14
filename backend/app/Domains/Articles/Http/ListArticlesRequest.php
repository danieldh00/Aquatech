<?php

namespace App\Domains\Articles\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the article list: search text (code, name, EAN, old number), category, supplier, kind, status, stock and the page.
 */
final class ListArticlesRequest extends FormRequest
{
    public const string ACTIVE = 'actief';

    public const string ARCHIVED = 'archief';

    /** Active and archived together (the "Toon" choice "Inclusief gearchiveerd"). */
    public const string ALL = 'alle';

    /** "Toon" choice: only articles with stock on hand (ADR 0030). */
    public const string WITH_STOCK = 'met-voorraad';

    /** "Toon" choice: only articles whose available stock is below the minimum (ADR 0030). */
    public const string BELOW_MINIMUM = 'onder-minimum';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'uuid'],
            'kind' => ['nullable', 'uuid'],
            'group' => ['nullable', 'uuid'],
            'supplier' => ['nullable', 'uuid'],
            'status' => ['nullable', 'string', Rule::in([self::ACTIVE, self::ARCHIVED, self::ALL])],
            'without_category' => ['nullable', 'boolean'],
            'concept' => ['nullable', 'boolean'],
            'stock' => ['nullable', 'string', Rule::in([self::WITH_STOCK, self::BELOW_MINIMUM])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }

    public function category(): string
    {
        return $this->string('category')->toString();
    }

    public function supplier(): string
    {
        return $this->string('supplier')->toString();
    }

    /** An article group: list its sub-articles (the expanded row of the list). */
    public function group(): string
    {
        return $this->string('group')->toString();
    }

    public function kind(): string
    {
        return $this->string('kind')->toString();
    }

    /** One of ACTIVE (default), ARCHIVED or ALL. */
    public function status(): string
    {
        $status = $this->string('status')->toString();

        return $status === '' ? self::ACTIVE : $status;
    }

    /** WITH_STOCK, BELOW_MINIMUM or '' (no stock filter). */
    public function stock(): string
    {
        return $this->string('stock')->toString();
    }

    public function pageNumber(): int
    {
        return max(1, $this->integer('page', 1));
    }

    public function perPage(): int
    {
        return max(1, $this->integer('per_page', 50));
    }
}
