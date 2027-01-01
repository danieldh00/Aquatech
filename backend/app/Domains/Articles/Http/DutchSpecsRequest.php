<?php

namespace App\Domains\Articles\Http;

use Illuminate\Foundation\Http\FormRequest;

/** The texts on the screen of the block "Specificaties", each once per attribute (Melding: TAK-0641). */
final class DutchSpecsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'texts' => ['required', 'array', 'list', 'max:300'],
            'texts.*.attribute' => ['required', 'uuid'],
            'texts.*.value' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return list<array{attribute: string, text: string}>
     */
    public function texts(): array
    {
        $texts = [];
        foreach ($this->array('texts') as $row) {
            if (is_array($row) && is_string($row['attribute'] ?? null) && is_string($row['value'] ?? null)) {
                $texts[] = ['attribute' => $row['attribute'], 'text' => $row['value']];
            }
        }

        return $texts;
    }
}
