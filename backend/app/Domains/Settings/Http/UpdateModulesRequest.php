<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\ModuleRegistry;
use App\Domains\Settings\SettingsText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A change in Beheer > Modules: `{ flags: { key: true|false } }`. All or nothing: one unknown key or a value that is
 * not true or false refuses the whole change.
 */
final class UpdateModulesRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['flags' => ['present', 'array']];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $flags = $this->input('flags');
            if (! is_array($flags)) {
                return;
            }
            foreach ($flags as $key => $value) {
                $key = (string) $key;
                if (ModuleRegistry::find($key) === null) {
                    $validator->errors()->add("flags.{$key}", SettingsText::get('module_unknown'));
                } elseif (! is_bool($value)) {
                    $validator->errors()->add("flags.{$key}", SettingsText::get('bool'));
                }
            }
        }];
    }

    /**
     * @return array<string, bool>
     */
    public function flags(): array
    {
        $flags = [];
        $input = $this->input('flags');
        foreach (is_array($input) ? $input : [] as $key => $value) {
            if (is_bool($value)) {
                $flags[(string) $key] = $value;
            }
        }

        return $flags;
    }
}
