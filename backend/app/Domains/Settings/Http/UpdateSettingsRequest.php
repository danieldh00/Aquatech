<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\PublicUrl;
use App\Domains\Settings\SettingDefinition;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsText;
use App\Domains\Settings\SettingType;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A change in Beheer > Instellingen: a flat object `{ key: value }` with only the settings that change. Every value is
 * checked strictly against its definition (no "1" for true, no "30" for 30). An empty secret or address (null after
 * Laravel's empty-string conversion) removes the stored value. Internal settings have their own route and are refused.
 */
final class UpdateSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $general = SettingsRegistry::general();
            $user = $this->user();
            $admin = $user instanceof User && $user->hasRight('beheer');
            foreach ($this->all() as $key => $value) {
                $key = (string) $key;
                $definition = $general[$key] ?? null;
                if (! $admin && in_array($key, SettingsRegistry::ADMIN_ONLY, true)) {
                    $validator->errors()->add($key, SettingsText::get('admin_only'));

                    continue;
                }
                $problem = $definition === null ? SettingsText::get('unknown') : self::problem($definition, $value);
                if ($problem !== null) {
                    $validator->errors()->add($key, $problem);
                }
            }
        }];
    }

    /**
     * The changed values by key, after validation. An empty secret or address is an empty string.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];
        foreach (array_intersect_key($this->all(), SettingsRegistry::general()) as $key => $value) {
            $values[(string) $key] = $value ?? '';
        }

        return $values;
    }

    private static function problem(SettingDefinition $definition, mixed $value): ?string
    {
        return match ($definition->type) {
            SettingType::Bool => is_bool($value) ? null : SettingsText::get('bool'),
            SettingType::Int => is_int($value) && $value >= ($definition->min ?? PHP_INT_MIN) && $value <= ($definition->max ?? PHP_INT_MAX)
                ? null
                : SettingsText::get('int', ['min' => $definition->min ?? 0, 'max' => $definition->max ?? 0]),
            SettingType::Choice => is_string($value) && array_key_exists($value, $definition->options) ? null : SettingsText::get('choice'),
            SettingType::Url => $value === null || (is_string($value) && (trim($value) === '' || PublicUrl::normalise($value) !== null))
                ? null
                : SettingsText::get('url', ['max' => PublicUrl::MAX]),
            SettingType::Text => self::textProblem($definition, $value),
            SettingType::Secret => self::secretProblem($definition, $value),
            SettingType::Internal => SettingsText::get('unknown'),
        };
    }

    private static function textProblem(SettingDefinition $definition, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            return SettingsText::get('invalid');
        }
        $text = trim($value);
        if ($text === '') {
            return null;
        }

        return mb_strlen($text) <= ($definition->max ?? 200) && preg_match($definition->pattern ?? '/^$/', $text) === 1 ? null : SettingsText::get('invalid');
    }

    private static function secretProblem(SettingDefinition $definition, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            return SettingsText::get('invalid');
        }
        $length = mb_strlen(trim($value));
        $min = $definition->min ?? 1;
        $max = $definition->max ?? 500;

        return $length === 0 || ($length >= $min && $length <= $max) ? null : SettingsText::get('secret_length', ['min' => $min, 'max' => $max]);
    }
}
