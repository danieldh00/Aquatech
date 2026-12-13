<?php

namespace App\Domains\Klanten\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A bulk action on a selection of customers from the list: archive, bring back or delete (administrator, with the password again), one to 100 customers.
 */
final class BulkCustomersRequest extends FormRequest
{
    public const string ARCHIVE = 'archive';

    public const string RESTORE = 'restore';

    public const string DELETE = 'delete';

    public const int MAX = 100;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in([self::ARCHIVE, self::RESTORE, self::DELETE])],
            'password' => ['required_if:action,'.self::DELETE, 'nullable', 'string', 'max:200'],
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    public function action(): string
    {
        return $this->string('action')->toString();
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
