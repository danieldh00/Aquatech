<?php

namespace App\Domains\Articles\Media\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Which empty fields to look for: the article (or some variants of the article group) and attributes of its category.
 * Ids that do not belong to the article are left out by ArticleSpecReading.
 */
final class ReadDocumentSpecsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'articles' => ['required', 'array', 'list', 'max:25'],
            'articles.*' => ['required', 'uuid'],
            'attributes' => ['required', 'array', 'list', 'max:150'],
            'attributes.*' => ['required', 'uuid'],
            // Texts that are on the screen but not saved yet: the same fact then gets the same spelling.
            'known' => ['sometimes', 'array', 'list', 'max:300'],
            'known.*.attribute' => ['required', 'uuid'],
            'known.*.value' => ['required', 'string', 'max:200'],
            // What is filled in on the screen, per article and attribute: it tells which row of a table to take.
            'filled' => ['sometimes', 'array', 'max:25'],
            'filled.*' => ['array', 'max:150'],
            'filled.*.*' => ['string', 'max:200'],
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(string $field): array
    {
        return array_values(array_filter($this->array($field), 'is_string'));
    }

    /**
     * @return array<string, list<string>> attribute id => texts on the screen
     */
    public function known(): array
    {
        $known = [];
        foreach ($this->array('known') as $row) {
            if (is_array($row) && is_string($row['attribute'] ?? null) && is_string($row['value'] ?? null)) {
                $known[$row['attribute']][] = $row['value'];
            }
        }

        return $known;
    }

    /**
     * @return array<string, array<string, string>> article id => attribute id => value on the screen
     */
    public function rowValues(): array
    {
        $filled = [];
        foreach ($this->array('filled') as $article => $values) {
            foreach (is_array($values) ? $values : [] as $attribute => $value) {
                if (is_string($value)) {
                    $filled[(string) $article][(string) $attribute] = $value;
                }
            }
        }

        return $filled;
    }
}
