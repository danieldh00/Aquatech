<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Merge\MergeSuggestions;
use App\Domains\Articles\SubItems\SubItemLinks;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Loose articles that become sub-articles of an existing article group (Melding: TAK-0081): the name of the option
 * (Maat, Kleur) and a value of that option per article, in the order the articles are given. With `move` they may come from
 * other main products (Melding: TAK-0647).
 */
final class LinkSubItemsRequest extends FormRequest
{
    /** @var array<string, Article> */
    private array $articles = [];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.($this->moves() ? SubItemRowsRequest::MAX_ROWS : MergeSuggestions::MAX_GROUP_SIZE)],
            'move' => ['boolean'],
            'ids.*' => ['uuid', 'distinct'],
            'attribute_name' => ['nullable', 'string', 'max:40'],
            'values' => ['required', 'array'],
            'values.*' => ['nullable', 'string'],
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
                /** @var Article $group */
                $group = $this->route('article');
                if (! $group->is_group || $group->archived_at !== null) {
                    $validator->errors()->add('article', ArticleText::get('link_group_invalid'));

                    return;
                }
                $ids = $this->ids();
                foreach (Article::query()->whereIn('id', $ids)->get() as $article) {
                    $this->articles[$article->id] = $article;
                }
                if (count($this->articles) !== count($ids)) {
                    $validator->errors()->add('ids', ArticleText::get('merge_few'));

                    return;
                }
                $taken = (new SubItemLinks)->takenValues($group, $this->attributeName());
                $seen = [];
                foreach ($ids as $id) {
                    $value = $this->valueOf($id);
                    $article = $this->articles[$id];
                    $problem = match (true) {
                        mb_strlen($value) > ArticleFields::VALUE_MAX => ['value_too_long', ['code' => $article->code, 'max' => ArticleFields::VALUE_MAX]],
                        $value === '' => ['merge_value_missing', []],
                        isset($seen[mb_strtolower($value)]) || isset($taken[mb_strtolower($value)]) => ['merge_value_twice', ['value' => $value]],
                        $article->group_id === $group->id => ['move_same_group', ['code' => $article->code]],
                        // An archived sub-article goes along with the others.
                        $article->archived_at !== null && ! ($this->moves() && $article->group_id !== null) => ['merge_archived', ['code' => $article->code]],
                        $article->group_id !== null && ! $this->moves() => ['merge_in_group', ['code' => $article->code]],
                        $article->is_group => ['merge_is_group', ['code' => $article->code]],
                        $article->unit !== $group->unit || $article->vat_rate !== $group->vat_rate || $article->revenue_group !== $group->revenue_group => ['merge_unlike', []],
                        default => null,
                    };
                    if ($problem !== null) {
                        $validator->errors()->add(in_array($problem[0], ['merge_value_missing', 'merge_value_twice', 'value_too_long'], true) ? 'values' : 'ids', ArticleText::get($problem[0], $problem[1]));

                        return;
                    }
                    $seen[mb_strtolower($value)] = true;
                }
            },
        ];
    }

    /** Whether sub-articles may leave their main product for this one (Melding: TAK-0647); the screen says so first. */
    public function moves(): bool
    {
        return $this->boolean('move');
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter($this->array('ids'), is_string(...)));
    }

    /**
     * The articles in the order of the request, loaded while validating.
     *
     * @return list<Article>
     */
    public function articles(): array
    {
        return array_map(fn (string $id): Article => $this->articles[$id], $this->ids());
    }

    /** The option name is not asked anymore (TAK-0157): the group's own, otherwise "Variant". */
    public function attributeName(): string
    {
        $given = $this->string('attribute_name')->trim()->toString();
        $group = $this->route('article');

        return $given !== '' ? $given : ($group instanceof Article ? SubItemLinks::attributeOf($group) : SubItemLinks::DEFAULT_ATTRIBUTE);
    }

    public function valueOf(string $id): string
    {
        $value = $this->array('values')[$id] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    /**
     * One option value per article id.
     *
     * @return array<string, string>
     */
    public function values(): array
    {
        $values = [];
        foreach ($this->ids() as $id) {
            $values[$id] = $this->valueOf($id);
        }

        return $values;
    }
}
