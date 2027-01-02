<?php

namespace App\Domains\Website\Settings;

use App\Domains\Website\Admin\Field;
use Illuminate\Foundation\Http\FormRequest;

/** PUT /api/website/settings/{part}: every field is text, as it is stored. */
final class SaveSettingsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(SettingsForms $forms): array
    {
        $more = $forms->rules();
        $rules = ['version' => ['required', 'string', 'max:64'], 'password' => ['nullable', 'string', 'max:255'], 'code' => ['nullable', 'string', 'max:20']];
        foreach ($this->fields() as $field) {
            $rules[$field->name] = [$field->required ? 'required' : 'nullable', ...$field->rules, ...($more[$field->name] ?? [])];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return array_column(array_map(static fn (Field $field): array => [$field->name, $field->label], $this->fields()), 1, 0);
    }

    /** @return array<string, string> */
    public function values(): array
    {
        $values = [];
        foreach ($this->fields() as $field) {
            $values[$field->name] = trim($this->string($field->name)->toString());
        }

        return $values;
    }

    /** @return list<Field> */
    private function fields(): array
    {
        $part = $this->route('part');

        return app(SettingsForms::class)->fields(is_string($part) ? $part : '');
    }
}
