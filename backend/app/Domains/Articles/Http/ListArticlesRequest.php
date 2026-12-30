<?php

namespace App\Domains\Articles\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the article list: search text (code, name, EAN, old number), category, supplier, kind, status, stock, supplier delivers and the page.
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

    /** "Laten leveren" choice: only articles the supplier delivers to the customer (TAK-0145). */
    public const string DELIVERS_ON = 'aan';

    /** "Laten leveren" choice: only articles we deliver ourselves (TAK-0145). */
    public const string DELIVERS_OFF = 'uit';

    /** Picker choice: only article groups ("hoofdproducten"). */
    public const string PICK_GROUP = 'groep';

    /** Picker choice: only articles outside a group. */
    public const string PICK_LOOSE = 'los';

    /** Picker choice: every article that is not a group, so also sub-articles. */
    public const string PICK_SINGLE = 'artikel';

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
            'spec_drafts' => ['nullable', 'boolean'],
            'stock' => ['nullable', 'string', Rule::in([self::WITH_STOCK, self::BELOW_MINIMUM])],
            'supplier_delivers' => ['nullable', 'string', Rule::in([self::DELIVERS_ON, self::DELIVERS_OFF])],
            'phase_out' => ['nullable', 'boolean'],
            'pick' => ['nullable', 'string', Rule::in([self::PICK_GROUP, self::PICK_LOOSE, self::PICK_SINGLE])],
            'grouped' => ['nullable', 'boolean'],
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

    /** DELIVERS_ON, DELIVERS_OFF or '' (no filter on "Laten leveren door leverancier"). */
    public function supplierDelivers(): string
    {
        return $this->string('supplier_delivers')->toString();
    }

    /** Only articles that are phased out (Melding: TAK-0589). */
    public function phaseOut(): bool
    {
        return $this->boolean('phase_out');
    }

    /** Whether the matching sub-articles are listed themselves, because a group never carries what is filtered on. */
    public function loose(): bool
    {
        return $this->phaseOut() || $this->supplierDelivers() === self::DELIVERS_ON;
    }

    /** PICK_GROUP, PICK_LOOSE, PICK_SINGLE or '' (no filter): a picker filters before the page is cut off (TAK-0391). */
    public function pick(): string
    {
        return $this->string('pick')->toString();
    }

    /**
     * The article list itself (TAK-0081, TAK-0143): a search shows the group of a matching sub-article instead of the
     * sub-article as a loose row. Pickers leave it off, they choose sub-articles.
     */
    public function grouped(): bool
    {
        return $this->boolean('grouped');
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
