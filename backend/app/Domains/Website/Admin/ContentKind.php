<?php

namespace App\Domains\Website\Admin;

use App\Domains\Website\Builder\Html;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One kind of content of the website. It describes its list and its form; ContentController and the screens in
 * frontend/src/views/website/ do the rest.
 */
abstract class ContentKind
{
    /** @var array<string, class-string<self>> The name in the address, in the order of the tabs. */
    public const array ALL = [
        'paginas' => Kinds\Pages::class,
        'diensten' => Kinds\Services::class,
        'projecten' => Kinds\Projects::class,
        'stappen' => Kinds\Steps::class,
        'reviews' => Kinds\Reviews::class,
    ];

    final public static function of(string $name): self
    {
        $class = self::ALL[$name] ?? abort(404);

        return app($class);
    }

    /** @return Builder<covariant Model> */
    abstract public function query(): Builder;

    /** "Dienst": in titles and messages. */
    abstract public function singular(): string;

    /** @return array<string, string> The columns of the list with their headings. */
    abstract public function columns(): array;

    /** @return list<string> What the list reads from the table besides the id. The long texts stay out. */
    abstract public function listed(): array;

    /** @return array<string, string|null> What the list shows of it, by column. `image` is a path inside /storage/. */
    abstract public function row(Model $item): array;

    /** @return list<Field> */
    abstract public function fields(): array;

    /** What an item is called in a message and in the audit log. */
    abstract public function name(Model $item): string;

    /** The address on the website; null when it has no page of its own. */
    public function address(Model $item): ?string
    {
        return null;
    }

    /** @param  Builder<covariant Model>  $query */
    public function sort(Builder $query): void
    {
        $query->orderBy('id');
    }

    public function canDelete(Model $item): bool
    {
        return true;
    }

    /** Whether this field of an existing item is fixed. */
    public function locked(Field $field): bool
    {
        return false;
    }

    /** What the form shows in a field: of a text only what may be on a page, because it is drawn in the app too. */
    public function shown(Field $field, Model $item): ?string
    {
        $value = $item->getAttribute($field->name);

        return is_string($value) && $field->type === 'html' ? Html::clean($value) : (is_scalar($value) ? (string) $value : null);
    }

    /** @return array<string, list<Closure>> More rules, by field. */
    public function rules(?Model $item): array
    {
        return [];
    }

    /** The photos below an item, of a kind that has them: the relation, and whether each has a text. */
    public function photos(): ?bool
    {
        return null;
    }

    /** @return array<string, mixed> What only the form of this kind needs. */
    public function extra(Model $item): array
    {
        return [];
    }
}
