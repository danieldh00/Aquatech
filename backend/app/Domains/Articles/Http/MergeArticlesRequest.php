<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\Merge\MergeSuggestions;
use App\Domains\Articles\SubItems\SubItemLinks;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Loose articles that become the sub-articles of a new article group: the code and name of the group, the name of the
 * option (Maat, Kleur) and a value of that option per article. With `move` they may come from other main products, and one is
 * enough (Melding: TAK-0647).
 */
final class MergeArticlesRequest extends FormRequest
{
    /** @var array<string, Article> */
    private array $articles = [];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', ...($this->moves() ? ['min:1', 'max:'.SubItemRowsRequest::MAX_ROWS] : ['min:2', 'max:'.MergeSuggestions::MAX_GROUP_SIZE])],
            'move' => ['boolean'],
            'ids.*' => ['uuid', 'distinct'],
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\-\/+ ]*$/'],
            'name' => ['required', 'string', 'max:200'],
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
                $ids = $this->ids();
                foreach (Article::query()->whereIn('id', $ids)->get() as $article) {
                    $this->articles[$article->id] = $article;
                }
                if (count($this->articles) !== count($ids)) {
                    $validator->errors()->add('ids', ArticleText::get('merge_few'));

                    return;
                }
                $seen = [];
                foreach ($ids as $id) {
                    $value = $this->valueOf($id);
                    if (mb_strlen($value) > ArticleFields::VALUE_MAX) {
                        $validator->errors()->add('values', ArticleText::get('value_too_long', ['code' => $this->articles[$id]->code, 'max' => ArticleFields::VALUE_MAX]));

                        return;
                    }
                    if ($value === '') {
                        $validator->errors()->add('values', ArticleText::get('merge_value_missing'));

                        return;
                    }
                    if (isset($seen[Str::lower($value)])) {
                        $validator->errors()->add('values', ArticleText::get('merge_value_twice', ['value' => $value]));

                        return;
                    }
                    $seen[Str::lower($value)] = true;
                }
                foreach ($this->articles as $article) {
                    $problem = match (true) {
                        $article->archived_at !== null && ! ($this->moves() && $article->group_id !== null) => 'merge_archived',
                        $article->group_id !== null && ! $this->moves() => 'merge_in_group',
                        $article->is_group => 'merge_is_group',
                        default => null,
                    };
                    if ($problem !== null) {
                        $validator->errors()->add('ids', ArticleText::get($problem, ['code' => $article->code]));

                        return;
                    }
                }
                $first = $this->articles()[0];
                foreach ($this->articles as $article) {
                    if ($article->unit !== $first->unit || $article->vat_rate !== $first->vat_rate || $article->revenue_group !== $first->revenue_group) {
                        $validator->errors()->add('ids', ArticleText::get('merge_unlike'));

                        return;
                    }
                }
                if (CodeRegistry::taken($this->code())) {
                    $validator->errors()->add('code', ArticleText::get('code_taken', ['code' => $this->code()]));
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

    public function code(): string
    {
        return Str::upper($this->string('code')->trim()->toString());
    }

    public function groupName(): string
    {
        return $this->string('name')->trim()->toString();
    }

    /** The option name is not asked anymore (TAK-0157): "Variant" unless given. */
    public function attributeName(): string
    {
        $given = $this->string('attribute_name')->trim()->toString();

        return $given !== '' ? $given : SubItemLinks::DEFAULT_ATTRIBUTE;
    }

    public function valueOf(string $id): string
    {
        $value = $this->array('values')[$id] ?? '';

        return is_string($value) ? trim($value) : '';
    }
}
