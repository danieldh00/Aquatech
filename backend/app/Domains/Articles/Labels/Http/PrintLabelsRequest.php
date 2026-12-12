<?php

namespace App\Domains\Articles\Labels\Http;

use App\Domains\Articles\Article;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The articles to print labels for, with the number of labels per article and the template.
 */
final class PrintLabelsRequest extends FormRequest
{
    public const int MAX_LABELS = 500;

    public const int MAX_ARTICLES = 200;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'template' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ARTICLES],
            'items.*' => ['array:id,qty'],
            'items.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:'.self::MAX_LABELS],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if (array_sum($this->quantities()) > self::MAX_LABELS) {
                    $validator->errors()->add('items', 'Hoogstens '.self::MAX_LABELS.' etiketten per keer.');

                    return;
                }
                $group = Article::query()->select(['code'])->whereIn('id', array_keys($this->quantities()))->where('is_group', true)->first();
                if ($group !== null) {
                    $validator->errors()->add('items', $group->code.' heeft subartikelen: druk de etiketten per subartikel af.');
                }
            },
        ];
    }

    /**
     * Article id to number of labels.
     *
     * @return array<string, int>
     */
    public function quantities(): array
    {
        $quantities = [];
        foreach ($this->array('items') as $item) {
            if (is_array($item) && is_string($item['id'] ?? null) && is_numeric($item['qty'] ?? null)) {
                // PostgreSQL returns uuids in lower case; the rule also lets upper case through.
                $quantities[strtolower($item['id'])] = (int) $item['qty'];
            }
        }

        return $quantities;
    }
}
