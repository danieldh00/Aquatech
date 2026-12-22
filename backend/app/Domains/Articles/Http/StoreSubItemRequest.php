<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\Kind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * A new sub-article of an article group: a value for every option of the group. With a kind the code is built from it
 * (diameter and thread); without one a typed code is used, otherwise `<group code>-<value>`.
 */
class StoreSubItemRequest extends FormRequest
{
    protected string $finalCode = '';

    /** @var array<string, string> */
    protected array $values = [];

    /** Prices sent by someone who may not set them are ignored (ADR 0168); the article starts without. */
    protected function prepareForValidation(): void
    {
        if (! ArticleFields::mayPrice($this)) {
            $this->replace($this->except(['cost_price_cents', 'sale_price_cents']));
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'values' => ['present', 'array', 'max:5'],
            'values.*' => ['nullable', 'string', 'max:'.ArticleFields::VALUE_MAX],
            'name' => ['nullable', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:40'],
            'diameter' => ['nullable', 'string', 'max:4'],
            'thread' => ['nullable', 'string', 'max:20'],
            'cost_price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'sale_price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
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
                $group = $this->group();
                if (! $group->is_group) {
                    $validator->errors()->add('article', ArticleText::get('group_only'));

                    return;
                }
                if (! $this->readValues($group, $validator)) {
                    return;
                }
                if ($this->valuesTaken($group)) {
                    $validator->errors()->add($this->firstOptionKey($group), ArticleText::get('sub_values_taken'));

                    return;
                }
                if (mb_strlen($this->subName()) > ArticleFields::NAME_MAX) {
                    $validator->errors()->add($this->firstOptionKey($group), ArticleText::get('sub_name_too_long', ['max' => ArticleFields::NAME_MAX]));

                    return;
                }
                $this->readCode($group, $validator);
            },
        ];
    }

    /**
     * Every option of the group needs a value. The values of the group are a suggestion: a value that is not in the list
     * is accepted (the group learns it, see `newOptions`); one that is spelled differently only in case keeps the group's spelling.
     * An error names the option it belongs to (`values.<option>`).
     */
    private function readValues(Article $group, Validator $validator): bool
    {
        $given = [];
        foreach ($this->array('values') as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $given[Str::lower($name)] = trim($value);
            }
        }
        $ok = true;
        foreach ($group->options as $option) {
            $chosen = $given[Str::lower($option['name'])] ?? '';
            if ($chosen === '') {
                $validator->errors()->add('values.'.$option['name'], ArticleText::get('sub_value_required', ['option' => $option['name']]));
                $ok = false;

                continue;
            }
            $match = $chosen;
            foreach ($option['values'] as $value) {
                if (Str::lower($value) === Str::lower($chosen)) {
                    $match = $value;
                }
            }
            $this->values[$option['name']] = $match;
        }

        return $ok;
    }

    private function firstOptionKey(Article $group): string
    {
        return isset($group->options[0]['name']) ? 'values.'.$group->options[0]['name'] : 'values';
    }

    /**
     * The options of the group with the values of this sub-article added (the list is a suggestion that grows).
     *
     * @return list<array{name: string, values: list<string>}>
     */
    public function grownOptions(?Article $locked = null): array
    {
        $options = [];
        foreach (($locked ?? $this->group())->options as $option) {
            $value = $this->values[$option['name']] ?? null;
            if ($value !== null && ! in_array($value, $option['values'], true)) {
                $option['values'][] = $value;
            }
            $options[] = $option;
        }

        return $options;
    }

    private function valuesTaken(Article $group): bool
    {
        foreach (Article::query()->select(['id', 'sub_values'])->where('group_id', $group->id)->get() as $sibling) {
            if ($sibling->sub_values == $this->values) {
                return true;
            }
        }

        return false;
    }

    private function readCode(Article $group, Validator $validator): void
    {
        $kind = $group->sub_group_id !== null ? Kind::query()->with('brand')->find($group->sub_group_id) : null;
        if ($kind !== null) {
            $result = CodeRegistry::forKind($kind, $this->string('diameter')->toString(), $this->string('thread')->toString(), false);
            if (isset($result['error'])) {
                $validator->errors()->add($this->filled('diameter') ? 'thread' : 'diameter', $result['error']);

                return;
            }
            $code = $result['code'] ?? '';
        } else {
            $code = $this->string('code')->trim()->toString();
            if ($code === '') {
                $code = $this->proposedCode($group);
            }
            if ($code === '' || preg_match(ArticleCode::FREE_CODE_PATTERN, $code) !== 1) {
                $validator->errors()->add('code', ArticleText::get($code === '' ? 'code_or_kind' : 'code_invalid'));

                return;
            }
        }
        if (CodeRegistry::taken($code)) {
            $validator->errors()->add('code', ArticleText::get('code_taken', ['code' => $code]));

            return;
        }
        $this->finalCode = $code;
    }

    /** A group without kind proposes `<group code>-<value>` (several options: values joined with a dash); an issued code is never touched. */
    protected function proposedCode(Article $group): string
    {
        $parts = [];
        foreach ($this->values as $value) {
            $part = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $value), '-');
            if ($part !== '') {
                $parts[] = $part;
            }
        }

        return $parts === [] ? '' : $group->code.'-'.implode('-', $parts);
    }

    public function group(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }

    public function code(): string
    {
        return $this->finalCode;
    }

    /**
     * @return array<string, string>
     */
    public function subValues(): array
    {
        return $this->values;
    }

    /** The given name, or the group name with the values. */
    public function subName(): string
    {
        $name = $this->string('name')->trim()->toString();

        return $name !== '' ? $name : trim($this->group()->name.' '.implode(' ', $this->values));
    }
}
