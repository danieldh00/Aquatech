<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Articles\InstallationTimes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * A new or changed category. A new one under a parent gets the level below it (at most three); moving only goes to a
 * parent of the same level as the current one, and a main category stays where it is.
 */
final class CategoryRequest extends FormRequest
{
    private ?Category $parent = null;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'uuid'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'archived' => ['nullable', 'boolean'],
            'install_minutes_hundredths' => ['nullable', 'integer', 'min:0', 'max:'.InstallationTimes::MAX],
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
                $parentId = $this->filled('parent_id') ? $this->string('parent_id')->toString() : null;
                if ($current !== null && $current->parent_id === null && $parentId !== null) {
                    $validator->errors()->add('parent_id', ArticleText::get('category_move_root'));

                    return;
                }
                if ($parentId !== null) {
                    $this->parent = Category::query()->select(['id', 'level', 'parent_id'])->find($parentId);
                    if ($this->parent === null || $this->parent->id === $current?->id) {
                        $validator->errors()->add('parent_id', ArticleText::get('category_parent_invalid'));

                        return;
                    }
                    if ($current === null && $this->parent->level >= Category::MAX_LEVEL) {
                        $validator->errors()->add('parent_id', ArticleText::get('category_too_deep'));

                        return;
                    }
                    if ($current !== null && $this->parent->level !== $current->level - 1) {
                        $validator->errors()->add('parent_id', ArticleText::get('category_parent_invalid'));

                        return;
                    }
                } elseif ($current !== null && $current->parent_id !== null) {
                    $validator->errors()->add('parent_id', ArticleText::get('category_parent_invalid'));

                    return;
                }
                $taken = Category::query()
                    ->whereRaw('lower(name) = ?', [Str::lower($this->name())])
                    ->where(fn ($query) => $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId));
                if ($current !== null) {
                    $taken->whereKeyNot($current->id);
                }
                if ($taken->exists()) {
                    $validator->errors()->add('name', ArticleText::get('category_name_taken', ['name' => $this->name()]));
                }
            },
        ];
    }

    public function current(): ?Category
    {
        $category = $this->route('category');

        return $category instanceof Category ? $category : null;
    }

    public function parent(): ?Category
    {
        return $this->parent;
    }

    /** The installation time per unit in hundredths of a minute, or null for none (Melding: TAK-0362). */
    public function installMinutes(): ?int
    {
        return $this->filled('install_minutes_hundredths') ? $this->integer('install_minutes_hundredths') : null;
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }
}
