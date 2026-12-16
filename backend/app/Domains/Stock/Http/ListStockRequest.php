<?php

namespace App\Domains\Stock\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the stock list: search text (code, name, EAN, old number), the "Toon" choice and the page.
 */
final class ListStockRequest extends FormRequest
{
    public const string ACTIVE = 'actief';

    public const string IN_STOCK = 'met-voorraad';

    public const string BELOW_MINIMUM = 'onder-minimum';

    public const string NO_SUPPLIER = 'zonder-leverancier';

    public const string SHORTAGE = 'tekort';

    public const string ALL = 'alle';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'show' => ['nullable', 'string', Rule::in([self::ACTIVE, self::IN_STOCK, self::BELOW_MINIMUM, self::NO_SUPPLIER, self::SHORTAGE, self::ALL])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }

    public function show(): string
    {
        $show = $this->string('show')->toString();

        return $show === '' ? self::ACTIVE : $show;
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
