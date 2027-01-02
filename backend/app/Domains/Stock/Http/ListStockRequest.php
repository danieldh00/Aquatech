<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\CategoryScope;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the stock list: search text (code, name, EAN, old number), a category, the "Toon" choice and the page.
 * With a date the list is the stock at the end of that day (Melding: TAK-0543) and "Toon" does not count.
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
            'category' => ['nullable', 'uuid'],
            'show' => ['nullable', 'string', Rule::in([self::ACTIVE, self::IN_STOCK, self::BELOW_MINIMUM, self::NO_SUPPLIER, self::SHORTAGE, self::ALL])],
            'date' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before_or_equal:'.now()->timezone('Europe/Amsterdam')->format('Y-m-d')],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }

    /**
     * The chosen category and the ones below it; null = every category.
     *
     * @return list<string>|null
     */
    public function categoryIds(): ?array
    {
        $category = $this->string('category')->toString();

        return CategoryScope::withChildren($category === '' ? [] : [$category]);
    }

    /** Whether the list is a part of the stock, so the tiles count that part (Melding: TAK-0678). */
    public function narrowed(): bool
    {
        return $this->search() !== '' || $this->string('category')->toString() !== '' || ! in_array($this->show(), [self::ACTIVE, self::ALL], true);
    }

    public function show(): string
    {
        $show = $this->string('show')->toString();

        return $show === '' ? self::ACTIVE : $show;
    }

    public function day(): ?CarbonImmutable
    {
        $date = $this->string('date')->toString();

        return $date === '' ? null : CarbonImmutable::parse($date);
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
