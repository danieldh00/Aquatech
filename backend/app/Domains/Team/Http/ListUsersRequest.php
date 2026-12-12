<?php

namespace App\Domains\Team\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of the staff list: search text, role, status and the page.
 */
final class ListUsersRequest extends FormRequest
{
    public const string ACTIVE = 'actief';

    public const string DISABLED = 'uitgeschakeld';

    private const int DEFAULT_PER_PAGE = 50;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', 'string', Rule::in([self::ACTIVE, self::DISABLED])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }

    public function roleKey(): string
    {
        return $this->string('role')->toString();
    }

    public function status(): string
    {
        return $this->string('status')->toString();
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
