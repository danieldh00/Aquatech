<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\SizeFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Article groups (main products) that merge into one (Melding: TAK-0194): the group that stays, the groups that go and,
 * for every sub-article of all of them, its place in the new order and its option value. The list must be exactly the
 * sub-articles the groups have now, so an article added meanwhile is never lost; option values must be filled in and
 * differ (no case) within the new group.
 */
final class MergeGroupsRequest extends FormRequest
{
    /** @var array<string, Article> */
    private array $groups = [];

    /** @var array<string, Article> */
    private array $subs = [];

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'keep_id' => ['required', 'uuid'],
            'group_ids' => ['required', 'array', 'min:2', 'max:20'],
            'group_ids.*' => ['uuid', 'distinct'],
            'sub_ids' => ['required', 'array', 'max:500'],
            'sub_ids.*' => ['uuid', 'distinct'],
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
                $problem = $this->problem();
                if ($problem !== null) {
                    $validator->errors()->add($problem[0], ArticleText::get($problem[1], $problem[2]));
                }
            },
        ];
    }

    /**
     * The first reason this merge is refused: the field, the text key and its values; null when it is fine.
     *
     * @return array{0: string, 1: string, 2: array<string, string|int>}|null
     */
    private function problem(): ?array
    {
        $groupIds = $this->groupIds();
        if (! in_array($this->keepId(), $groupIds, true)) {
            return ['keep_id', 'group_merge_keep', []];
        }
        foreach (Article::query()->whereIn('id', $groupIds)->get() as $group) {
            $this->groups[$group->id] = $group;
        }
        if (count($this->groups) !== count($groupIds)) {
            return ['group_ids', 'group_merge_few', []];
        }
        $keep = $this->groups[$this->keepId()];
        foreach ($this->groups as $group) {
            if (! $group->is_group || $group->archived_at !== null || $group->group_id !== null) {
                return ['group_ids', 'group_merge_invalid', ['code' => $group->code]];
            }
            if ($group->unit !== $keep->unit || $group->vat_rate !== $keep->vat_rate || $group->revenue_group !== $keep->revenue_group) {
                return ['group_ids', 'group_merge_unlike', ['code' => $group->code]];
            }
        }
        foreach (Article::query()->whereIn('group_id', $groupIds)->get() as $sub) {
            $this->subs[$sub->id] = $sub;
        }
        $given = $this->subIds();
        if (count($given) !== count($this->subs) || array_diff($given, array_keys($this->subs)) !== []) {
            return ['sub_ids', 'group_merge_subs', []];
        }
        $seen = [];
        foreach ($given as $id) {
            $value = $this->valueOf($id);
            if ($value === '') {
                return ['values', 'group_merge_value_missing', ['code' => $this->subs[$id]->code]];
            }
            if (mb_strlen($value) > ArticleFields::VALUE_MAX) {
                return ['values', 'value_too_long', ['code' => $this->subs[$id]->code, 'max' => ArticleFields::VALUE_MAX]];
            }
            if (isset($seen[mb_strtolower($value)])) {
                return ['values', 'group_merge_value_twice', ['value' => $value]];
            }
            $seen[mb_strtolower($value)] = true;
        }

        return null;
    }

    public function keepId(): string
    {
        return $this->string('keep_id')->toString();
    }

    /**
     * @return list<string>
     */
    public function groupIds(): array
    {
        return array_values(array_filter($this->array('group_ids'), is_string(...)));
    }

    /**
     * @return list<string>
     */
    public function subIds(): array
    {
        return array_values(array_filter($this->array('sub_ids'), is_string(...)));
    }

    /** The group that stays, loaded while validating. */
    public function keep(): Article
    {
        return $this->groups[$this->keepId()];
    }

    /**
     * The groups that disappear, loaded while validating.
     *
     * @return list<Article>
     */
    public function others(): array
    {
        return array_values(array_filter($this->groups, fn (Article $group): bool => $group->id !== $this->keepId()));
    }

    /**
     * All sub-articles in the order of the request, loaded while validating.
     *
     * @return list<Article>
     */
    public function orderedSubs(): array
    {
        return array_map(fn (string $id): Article => $this->subs[$id], $this->subIds());
    }

    public function valueOf(string $id): string
    {
        $value = $this->array('values')[$id] ?? '';

        return is_string($value) ? SizeFormat::normalize(trim($value)) : '';
    }

    /**
     * One option value per sub-article id.
     *
     * @return array<string, string>
     */
    public function values(): array
    {
        $values = [];
        foreach ($this->subIds() as $id) {
            $values[$id] = $this->valueOf($id);
        }

        return $values;
    }
}
