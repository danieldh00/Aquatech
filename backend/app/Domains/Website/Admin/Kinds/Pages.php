<?php

namespace App\Domains\Website\Admin\Kinds;

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Field;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Pages\LocationAddress;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The pages of the menu and the location pages. */
final class Pages extends ContentKind
{
    public function __construct(private readonly DatabasePages $site) {}

    /** @return Builder<Page> */
    public function query(): Builder
    {
        return Page::withDrafts()->with('layout:id,page_id,live');
    }

    public function singular(): string
    {
        return 'Pagina';
    }

    public function columns(): array
    {
        return ['name' => 'Paginatitel', 'title' => 'Titel', 'editor' => 'Gemaakt in', 'status' => 'Status'];
    }

    public function row(Model $item): array
    {
        return $item instanceof Page ? [
            'name' => $item->shownName(),
            'title' => $item->title,
            'editor' => match ($item->layout?->live) {
                null => 'Formulier', // nothing was made in the page builder
                true => 'Paginabouwer',
                false => 'Formulier (concept in de bouwer)', // or turned off again
            },
            'status' => $item->is_draft ? 'Concept' : 'Online',
        ] : [];
    }

    public function name(Model $item): string
    {
        return $item instanceof Page ? $item->shownName() : '';
    }

    public function address(Model $item): ?string
    {
        return $item instanceof Page && self::canBuild($item) && ! $item->is_draft ? $this->site->address($item) : null;
    }

    /** A page has an address that search engines know. */
    public function canDelete(Model $item): bool
    {
        return false;
    }

    /** The name of a page is its address, so it stays once the page is there. */
    public function locked(Field $field): bool
    {
        return $field->name === 'name';
    }

    /** A name from before the change of the addresses is shown as a new one. */
    public function shown(Field $field, Model $item): ?string
    {
        return $field->name === 'name' && $item instanceof Page ? $item->shownName() : parent::shown($field, $item);
    }

    /** Two pages with one address: visitors would only see the first. */
    public function rules(?Model $item): array
    {
        return $item !== null ? [] : ['name' => [static function (string $attribute, mixed $name, Closure $fail): void {
            $stored = LocationAddress::stored(is_string($name) ? $name : '');
            $slug = LocationAddress::slug($stored);
            if ($slug === '') {
                $fail('Gebruik letters of cijfers: de naam bepaalt het adres.');
            } elseif (self::isTaken($stored)) {
                $fail("Op het adres /beregening/{$slug} staat al een pagina of een concept.");
            }
        }]];
    }

    /** Whether a page or a draft already has the address that this name makes. */
    public static function isTaken(string $name): bool
    {
        $slug = LocationAddress::slug($name);

        return Page::withDrafts()->pluck('name')->contains(static fn (mixed $other): bool => is_string($other)
            && ($other === $name || LocationAddress::slug($other) === $slug));
    }

    public function fields(): array
    {
        return [
            Field::text('name', 'Paginatitel', required: true, hint: 'Bepaalt het adres: beregening_zwolle staat op /beregening/zwolle. Namen die beginnen met beregening_ komen vanzelf op de sitemap. Na het opslaan ligt de naam vast, want Google onthoudt het adres.'),
            Field::text('title', 'Titel'),
            Field::text('title2', 'Titel 2'),
            Field::text('title3', 'Titel 3'),
            ...Field::texts(),
            ...array_map(static fn (int $number): Field => Field::image("image{$number}", "Foto {$number}"), range(1, 6)),
            Field::text('meta_title', 'Meta titel', section: 'Zoekmachines'),
            ...Field::meta(),
        ];
    }

    /** Whether the page builder can make this page: not a row without a page of its own, such as the proof for Google. */
    public static function canBuild(Page $page): bool
    {
        return in_array($page->name, DatabasePages::FIXED, true) || str_starts_with($page->name, Page::LOCATION);
    }

    public function extra(Model $item): array
    {
        return $item instanceof Page && self::canBuild($item) ? ['builder' => ['live' => $item->layout->live ?? false]] : [];
    }
}
