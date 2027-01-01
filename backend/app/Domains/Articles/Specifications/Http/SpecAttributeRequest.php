<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Specifications\ArticleSpecValue;
use App\Domains\Articles\Specifications\CategorySpecAttribute;
use App\Domains\Articles\Specifications\SpecAttribute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A new or changed attribute. Name and unit together are unique. Once articles have values or a
 * category has a default value (TAK-0629), the type stays, a used
 * choice cannot be removed and "Meerdere waarden toegestaan" cannot go off while an article has more than one value.
 */
final class SpecAttributeRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', 'string', Rule::in(SpecAttribute::TYPES)],
            'unit' => ['nullable', 'string', 'max:20'],
            'choices' => ['nullable', 'array', 'max:200'],
            'choices.*' => ['nullable', 'string', 'max:80'],
            'multiple' => ['nullable', 'boolean'],
            'customer_help' => ['nullable', 'string', 'max:1000'],
            'search_hints' => ['nullable', 'string', 'max:1000'],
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
                $current = $this->current();
                $taken = SpecAttribute::query()->whereRaw('lower(name) = ? and lower(unit) = ?', [mb_strtolower($this->name()), mb_strtolower($this->unit())]);
                if ($current !== null) {
                    $taken->whereKeyNot($current->id);
                }
                if ($taken->exists()) {
                    $validator->errors()->add('name', ArticleText::get('spec_attribute_taken'));

                    return;
                }
                if ($this->type() === SpecAttribute::CHOICE && $this->choices() === []) {
                    $validator->errors()->add('choices', ArticleText::get('spec_choices_required'));

                    return;
                }
                if ($current === null) {
                    return;
                }
                $used = ArticleSpecValue::query()->where('spec_attribute_id', $current->id);
                $defaults = CategorySpecAttribute::query()->where('spec_attribute_id', $current->id)->whereNotNull('default_values');
                if ($current->type !== $this->type() && ($count = (clone $used)->count()) > 0) {
                    $validator->errors()->add('type', ArticleText::get('spec_type_in_use', ['count' => $count]));

                    return;
                }
                if ($current->type !== $this->type() && (clone $defaults)->exists()) {
                    $validator->errors()->add('type', ArticleText::get('spec_type_in_default'));

                    return;
                }
                if ($current->type !== SpecAttribute::CHOICE) {
                    return;
                }
                foreach (array_diff($current->choices, $this->choices()) as $removed) {
                    if ((clone $used)->whereRaw('"values" @> ?::jsonb', [json_encode([$removed])])->exists()) {
                        $validator->errors()->add('choices', ArticleText::get('spec_choice_in_use', ['choice' => $removed]));

                        return;
                    }
                    if ((clone $defaults)->whereRaw('default_values @> ?::jsonb', [json_encode([$removed])])->exists()) {
                        $validator->errors()->add('choices', ArticleText::get('spec_choice_in_default', ['choice' => $removed]));

                        return;
                    }
                }
                if ($current->multiple && ! $this->multiple() && (clone $used)->where(DB::raw('jsonb_array_length("values")'), '>', 1)->exists()) {
                    $validator->errors()->add('multiple', ArticleText::get('spec_multiple_in_use'));

                    return;
                }
                if ($current->multiple && ! $this->multiple() && (clone $defaults)->where(DB::raw('jsonb_array_length(default_values)'), '>', 1)->exists()) {
                    $validator->errors()->add('multiple', ArticleText::get('spec_multiple_in_default'));
                }
            },
        ];
    }

    public function current(): ?SpecAttribute
    {
        $attribute = $this->route('specAttribute');

        return $attribute instanceof SpecAttribute ? $attribute : null;
    }

    public function name(): string
    {
        return $this->string('name')->squish()->toString();
    }

    public function type(): string
    {
        return $this->string('type')->toString();
    }

    public function unit(): string
    {
        return $this->string('unit')->squish()->toString();
    }

    /**
     * The choices without empty or double ones, in the given order; only for a choice list.
     *
     * @return list<string>
     */
    public function choices(): array
    {
        if ($this->type() !== SpecAttribute::CHOICE) {
            return [];
        }
        $choices = [];
        foreach ((array) $this->input('choices', []) as $choice) {
            $text = trim(preg_replace('/\s+/u', ' ', is_scalar($choice) ? (string) $choice : '') ?? '');
            if ($text !== '' && ! in_array(mb_strtolower($text), array_map('mb_strtolower', $choices), true)) {
                $choices[] = $text;
            }
        }

        return $choices;
    }

    public function multiple(): bool
    {
        return $this->type() === SpecAttribute::CHOICE && $this->boolean('multiple');
    }

    /**
     * The explanation for customers and the search hints only when they were sent: a screen from before such a field must not empty it.
     *
     * @return array{name: string, type: string, unit: string, choices: list<string>, multiple: bool, customer_help?: string, search_hints?: string}
     */
    public function fields(): array
    {
        $fields = ['name' => $this->name(), 'type' => $this->type(), 'unit' => $this->unit(), 'choices' => $this->choices(), 'multiple' => $this->multiple()];

        foreach (['customer_help', 'search_hints'] as $text) {
            if ($this->has($text)) {
                $fields[$text] = $this->string($text)->trim()->toString();
            }
        }

        return $fields;
    }
}
