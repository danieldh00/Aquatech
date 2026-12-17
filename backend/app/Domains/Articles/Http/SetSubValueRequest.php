<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\SizeFormat;
use App\Domains\Articles\SubItems\SubItemLinks;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The new option value ("Optiewaarde in dropdown") of one sub-article (Melding: TAK-0157): not empty, not longer than the
 * article name limit, and not the value of another sub-article of the same group.
 */
final class SetSubValueRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['value' => ['present', 'nullable', 'string']];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $sub = $this->route('article');
            if ($validator->errors()->isNotEmpty() || ! $sub instanceof Article) {
                return;
            }
            $group = $sub->articleGroup;
            if ($group === null) {
                $validator->errors()->add('article', ArticleText::get('regroup_not_sub'));

                return;
            }
            $value = $this->value();
            $attribute = array_key_first((array) $sub->sub_values) ?? SubItemLinks::attributeOf($group);
            $problem = match (true) {
                $value === '' => ['merge_value_missing', []],
                mb_strlen($value) > ArticleFields::VALUE_MAX => ['value_too_long', ['code' => $sub->code, 'max' => ArticleFields::VALUE_MAX]],
                (new SubItemLinks)->valueTaken($group, (string) $attribute, $value, $sub->id) => ['sub_values_taken', []],
                default => null,
            };
            if ($problem !== null) {
                $validator->errors()->add('value', ArticleText::get($problem[0], $problem[1]));
            }
        }];
    }

    public function value(): string
    {
        return SizeFormat::normalize($this->string('value')->trim()->toString());
    }
}
