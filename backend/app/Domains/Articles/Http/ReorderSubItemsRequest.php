<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The sub-articles of an article group in the order they must show (Melding: TAK-0081): the ids of sub-articles of
 * that group, first to last.
 */
final class ReorderSubItemsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['uuid', 'distinct'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $group = $this->route('article');
            if ($validator->errors()->isNotEmpty() || ! $group instanceof Article) {
                return;
            }
            if (! $group->is_group || Article::query()->where('group_id', $group->id)->whereIn('id', $this->ids())->count() !== count($this->ids())) {
                $validator->errors()->add('ids', ArticleText::get('reorder_invalid'));
            }
        }];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter($this->array('ids'), is_string(...)));
    }
}
