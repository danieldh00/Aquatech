<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Colors;
use App\Domains\Settings\SettingsText;
use App\Domains\Settings\Theme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A new colour theme: `navy`, `green` and `teal` as #rrggbb (#rgb and without # also accepted). A missing or empty
 * colour means the default. The main and action colour carry white text, so they must have enough contrast.
 */
final class ThemeRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [];
        foreach (array_keys(Theme::FIELDS) as $field) {
            $rules[$field] = ['sometimes', 'nullable', 'string', 'max:20'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['navy' => 'hoofdkleur', 'green' => 'actiekleur', 'teal' => 'accentkleur'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->colors() as $field => $color) {
                $hex = Colors::hex($color);
                $problem = $hex === null ? SettingsText::get('color') : Theme::problem($field, $hex);
                if ($problem !== null && ! $validator->errors()->has($field)) {
                    $validator->errors()->add($field, $problem);
                }
            }
        }];
    }

    /**
     * The chosen colours as given (only the filled-in fields).
     *
     * @return array<string, string>
     */
    public function colors(): array
    {
        $colors = [];
        foreach (array_keys(Theme::FIELDS) as $field) {
            $value = $this->input($field);
            if (is_string($value) && trim($value) !== '') {
                $colors[$field] = $value;
            }
        }

        return $colors;
    }
}
