<?php

namespace App\Domains\Articles\Specifications\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Changed cells of the grid: `cells[articleId][attributeId]` = the typed value (text, or a list for several choices;
 * empty removes the value). The values themselves are checked against the attribute by SpecValues.
 */
final class UpdateArticleSpecsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'cells' => ['required', 'array', 'max:600'],
            'cells.*' => ['array', 'max:150'],
            'cells.*.*' => ['nullable'],
            'cells.*.*.*' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function cells(): array
    {
        $cells = [];
        foreach ((array) $this->input('cells', []) as $articleId => $byAttribute) {
            foreach ((array) $byAttribute as $attributeId => $value) {
                if (is_string($value) && mb_strlen($value) > 1000) {
                    $value = mb_substr($value, 0, 1000);
                }
                $cells[(string) $articleId][(string) $attributeId] = $value;
            }
        }

        return $cells;
    }
}
