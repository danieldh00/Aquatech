<?php

namespace App\Domains\Suppliers\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the supplier list: search text, status and the page.
 */
final class ListSuppliersRequest extends FormRequest
{
    public const string ACTIVE = 'actief';

    public const string ARCHIVED = 'archief';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in([self::ACTIVE, self::ARCHIVED])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }

    /** Active suppliers unless the archive is asked for. */
    public function status(): string
    {
        $status = $this->string('status')->toString();

        return $status === '' ? self::ACTIVE : $status;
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
