<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\SizeFormat;
use App\Domains\Articles\SubItems\SubItemLinks;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * "Losmaken" or "Verplaatsen" of a sub-article (Melding: TAK-0081): without `group_id` the article becomes a loose
 * article; with one it moves to that group with a value of one of its options.
 */
final class RegroupSubItemRequest extends FormRequest
{
    private ?Article $target = null;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'group_id' => ['nullable', 'uuid'],
            'attribute_name' => ['nullable', 'string', 'max:40'],
            'value' => ['required_with:group_id', 'nullable', 'string', 'max:'.ArticleFields::VALUE_MAX],
        ];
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
            if ($sub->group_id === null) {
                $validator->errors()->add('article', ArticleText::get('regroup_not_sub'));

                return;
            }
            if (! $this->filled('group_id')) {
                return;
            }
            $target = Article::query()->find($this->string('group_id')->toString());
            if ($target === null || ! $target->is_group || $target->archived_at !== null || $target->id === $sub->group_id) {
                $validator->errors()->add('group_id', ArticleText::get('link_group_invalid'));

                return;
            }
            if ($sub->unit !== $target->unit || $sub->vat_rate !== $target->vat_rate || $sub->revenue_group !== $target->revenue_group) {
                $validator->errors()->add('group_id', ArticleText::get('merge_unlike'));

                return;
            }
            if ((new SubItemLinks)->valueTaken($target, $this->attributeName(), $this->value())) {
                $validator->errors()->add('value', ArticleText::get('merge_value_twice', ['value' => $this->value()]));

                return;
            }
            $this->target = $target;
        }];
    }

    /** The group to move to, or null to make the article loose. */
    public function target(): ?Article
    {
        return $this->target;
    }

    /** The option name is not asked anymore (TAK-0157): the target group's own, otherwise "Variant". */
    public function attributeName(): string
    {
        $given = $this->string('attribute_name')->trim()->toString();
        if ($given !== '') {
            return $given;
        }
        $target = $this->filled('group_id') ? Article::query()->find($this->string('group_id')->toString()) : null;

        return $target instanceof Article ? SubItemLinks::attributeOf($target) : SubItemLinks::DEFAULT_ATTRIBUTE;
    }

    public function value(): string
    {
        return SizeFormat::normalize($this->string('value')->trim()->toString());
    }
}
