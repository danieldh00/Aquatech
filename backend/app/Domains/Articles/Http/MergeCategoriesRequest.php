<?php

namespace App\Domains\Articles\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Categories that merge into one target category (Melding: TAK-0195). The rules about what may merge are checked by
 * `CategoryMerge::plan`, which both the preview and the merge call.
 */
final class MergeCategoriesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['uuid', 'distinct'],
            'target_id' => ['required', 'uuid'],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter($this->array('ids'), is_string(...)));
    }

    public function targetId(): string
    {
        return $this->string('target_id')->toString();
    }
}
