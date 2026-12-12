<?php

namespace App\Domains\Purchasing\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A list of ids under `ids` (orders to approve) or `article_ids` (articles to dismiss or restore). For a dismissal the
 * list may be left out: then the whole proposal is dismissed.
 */
final class IdListRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $required = $this->routeIs('purchasing.proposals.dismiss') ? 'nullable' : 'required';
        $field = $this->routeIs('purchasing.proposals.approve') ? 'ids' : 'article_ids';

        return [
            $field => [$required, 'array', 'min:1', 'max:500'],
            $field.'.*' => ['uuid', 'distinct'],
        ];
    }

    /**
     * @return list<string>|null
     */
    public function ids(string $field): ?array
    {
        $ids = $this->input($field);
        if (! is_array($ids)) {
            return null;
        }

        return array_values(array_map(fn (mixed $id): string => is_string($id) ? $id : '', $ids));
    }
}
