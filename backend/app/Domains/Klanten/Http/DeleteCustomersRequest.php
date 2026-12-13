<?php

namespace App\Domains\Klanten\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Deleting customers for good: one to 100 customers and the password of the administrator again.
 */
final class DeleteCustomersRequest extends FormRequest
{
    public const int MAX = 100;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX],
            'ids.*' => ['required', 'uuid', 'distinct'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        $ids = $this->input('ids');

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }
}
