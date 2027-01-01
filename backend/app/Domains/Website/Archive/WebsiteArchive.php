<?php

namespace App\Domains\Website\Archive;

use App\Domains\Website\Admin\Kinds\Projects;
use App\Domains\Website\Admin\Kinds\Services;
use App\Domains\Website\Images\ImageLibrary;
use App\Domains\Website\Locations\LocationCopies;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\PageLayout;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\ProjectPhoto;
use App\Domains\Website\Models\Review;
use App\Domains\Website\Models\Service;
use App\Domains\Website\Models\ServicePhoto;
use App\Domains\Website\Models\Step;
use App\Domains\Website\Pages\LocationAddress;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything of the website that was deleted and can still come back. The photos of an archived service or project are not in it by
 * themselves: they go and come back with it.
 *
 * @phpstan-type Item Service|Project|ServicePhoto|ProjectPhoto|Step|Review|Page
 */
final readonly class WebsiteArchive
{
    /** The kinds, with the columns to search in. A photo comes after what it belongs to, so that both can come back at once. */
    private const array KINDS = [
        'dienst' => ['label' => 'Dienst', 'model' => Service::class, 'search' => ['title', 'slug']],
        'project' => ['label' => 'Project', 'model' => Project::class, 'search' => ['title', 'slug']],
        'concept' => ['label' => 'Concept', 'model' => Page::class, 'search' => ['title', 'name']],
        'afbeelding' => ['label' => 'Foto bij een dienst', 'model' => ServicePhoto::class, 'search' => []],
        'projectfoto' => ['label' => 'Foto bij een project', 'model' => ProjectPhoto::class, 'search' => ['text']],
        'stap' => ['label' => 'Stap', 'model' => Step::class, 'search' => ['title', 'description']],
        'review' => ['label' => 'Review', 'model' => Review::class, 'search' => ['name', 'text']],
    ];

    /** The tables that can show an image, in a column or inside a text. An original with a lighter photo can be put back, so it counts too. */
    private const array WITH_IMAGES = ['site_pages', 'site_services', 'site_service_photos', 'site_projects', 'site_project_photos', 'site_page_layouts', 'site_lighter_photos'];

    public const int PER_PAGE = 50;

    public function __construct(private ImageLibrary $images, private Services $services, private Projects $projects, private Tenancy $tenancy) {}

    /** @return array<string, string> */
    public static function labels(): array
    {
        return array_map(static fn (array $kind): string => $kind['label'], self::KINDS);
    }

    /**
     * What was deleted last comes first.
     *
     * @return array{total: int, items: list<array{key: string, kind: string, item: Item}>}
     */
    public function page(string $search, string $only, int $page): array
    {
        $all = null;
        foreach (self::KINDS as $name => $kind) {
            // Searching in a kind without texts finds nothing.
            if (($only !== '' && $only !== $name) || ($search !== '' && $kind['search'] === [])) {
                continue;
            }
            $query = DB::table((new $kind['model'])->getTable())->where('tenant_id', $this->tenancy->id())->whereNotNull('deleted_at')
                ->selectRaw('?::text as kind, id, deleted_at', [$name])
                ->when($search !== '', static fn (Builder $query): Builder => $query
                    ->whereAny($kind['search'], 'ilike', '%'.addcslashes($search, '%_\\').'%'));
            $all = $all?->unionAll($query) ?? $query;
        }
        if ($all === null) {
            return ['total' => 0, 'items' => []];
        }

        $rows = DB::query()->fromSub($all, 'archive');
        $total = (clone $rows)->count();
        $keys = [];
        foreach ($rows->orderByDesc('deleted_at')->orderBy('kind')->orderByDesc('id')->forPage($page, self::PER_PAGE)->get() as $row) {
            if (isset($row->kind, $row->id) && is_string($row->kind) && is_string($row->id)) {
                $keys[] = "{$row->kind}:{$row->id}";
            }
        }
        $items = $this->find($keys);

        return ['total' => $total, 'items' => array_values(array_filter(array_map(static fn (string $key): ?array => isset($items[$key])
            ? ['key' => $key, 'kind' => Str::before($key, ':'), 'item' => $items[$key]]
            : null, $keys)))];
    }

    /**
     * @param  list<string>  $keys  such as "dienst:<id>"
     * @param  bool  $lock  Inside a transaction: nobody else puts one back or deletes it in the meantime
     * @return array<string, Item> by key, in the order of the kinds
     */
    public function find(array $keys, bool $lock = false): array
    {
        $found = [];
        foreach (self::KINDS as $name => $kind) {
            $ids = [];
            foreach ($keys as $key) {
                if (str_starts_with($key, "{$name}:") && Str::isUuid(Str::after($key, ':'))) {
                    $ids[] = Str::after($key, ':');
                }
            }
            if ($ids === []) {
                continue;
            }
            /** @var Collection<int, Item> $items */
            $items = $kind['model']::onlyTrashed()->withoutGlobalScope(Page::ONLINE)->whereKey($ids)
                ->when(in_array($name, ['afbeelding', 'projectfoto'], true), static fn ($query) => $query->with('owner:id,title'))
                ->when($lock, static fn ($query) => $query->orderBy('id')->lockForUpdate())->get();
            foreach ($items as $item) {
                $found["{$name}:{$item->id}"] = $item;
            }
        }

        return $found;
    }

    /** @param  Item  $item */
    public function name(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|Page $item): string
    {
        return match (true) {
            $item instanceof ServicePhoto, $item instanceof ProjectPhoto => 'Foto bij '.($item->owner->title ?? 'onbekend'),
            $item instanceof Review => $item->name,
            $item instanceof Page => $item->title ?? $item->shownName(),
            default => $item->title,
        };
    }

    /**
     * A line to recognise it by.
     *
     * @param  Item  $item
     */
    public function details(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|Page $item): string
    {
        return match (true) {
            $item instanceof Service => "/diensten/{$item->slug}",
            $item instanceof Project => "/project/{$item->slug}",
            $item instanceof Page => LocationAddress::of($item->name),
            $item instanceof Review => Str::limit(Str::squish($item->text), 120),
            $item instanceof Step => "Stap {$item->number}",
            $item instanceof ProjectPhoto => Str::limit(Str::squish(html_entity_decode(strip_tags($item->text ?? ''))), 120),
            default => '',
        };
    }

    /**
     * The path of its image inside /storage/.
     *
     * @param  Item  $item
     */
    public function image(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|Page $item): ?string
    {
        return $item instanceof Step || $item instanceof Review || $item instanceof Page ? null : $item->image;
    }

    /**
     * Puts it back as it was, with the same address.
     *
     * @param  Item  $item
     * @return string|null Why that is not possible now; null when it is back.
     */
    public function restore(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|Page $item): ?string
    {
        $parent = $item instanceof ServicePhoto || $item instanceof ProjectPhoto ? $this->parent($item) : null;
        $obstacle = match (true) {
            $parent?->trashed() === true => "zet eerst {$parent->title} terug.",
            $item instanceof Service && $this->services->slugTaken($item->slug, $item) => "het adres /diensten/{$item->slug} is nu van een andere dienst.",
            $item instanceof Project && $this->projects->slugTaken($item->slug, $item) => "het adres /project/{$item->slug} is nu van een ander project.",
            $item instanceof Page && LocationCopies::isTaken($item->name) => 'op het adres '.LocationAddress::of($item->name).' staat nu een andere pagina of een ander concept.',
            default => null,
        };
        if ($obstacle === null) {
            $item->restore();
        }

        return $obstacle;
    }

    /**
     * Deletes it for good, with its photos and the images that nothing else shows.
     *
     * @param  Item  $item
     */
    public function destroy(Service|Project|ServicePhoto|ProjectPhoto|Step|Review|Page $item): void
    {
        $images = [];
        if ($item instanceof Service || $item instanceof Project) {
            foreach ($item->photos()->withTrashed()->get() as $photo) {
                $images[] = $photo->image;
            }
        }
        if ($item instanceof Page) {
            $layout = PageLayout::query()->where('page_id', $item->id)->first();
            $blocks = [$layout?->draft, $layout?->published, $layout?->previous];
            array_walk_recursive($blocks, static function (mixed $value) use (&$images): void {
                if (is_string($value) && str_starts_with($value, 'images/')) {
                    $images[] = $value;
                }
            });
        }
        foreach ($item->getAttributes() as $column => $value) {
            if (is_string($value) && preg_match('/^image\d?$/', $column) === 1) {
                $images[] = $value;
            }
        }
        // The database deletes the rows of the photos, or of the page builder, along with it.
        $item->forceDelete();
        foreach (array_unique($images) as $image) {
            if (! $this->isUsed($image)) {
                $this->images->remove($image);
            }
        }
    }

    /**
     * Whether something else, in the archive too, still shows this image. In a text a space or a bracket can be written in more ways
     * (%20), so of such a name only the longest part without them counts: an image that stays for nothing does no harm.
     */
    private function isUsed(string $image): bool
    {
        if (preg_match('~[^\w./-]~', $image) === 1) {
            $parts = (array) preg_split('~[^\w.-]+~', Str::after($image, 'images/'));
            usort($parts, static fn (mixed $a, mixed $b): int => strlen((string) $b) <=> strlen((string) $a));
            $image = (string) $parts[0];
        }

        return array_any(self::WITH_IMAGES, fn (string $table): bool => DB::table($table)->where('tenant_id', $this->tenancy->id())
            ->whereRaw("strpos({$table}::text, ?) > 0", [$image])->exists());
    }

    private function parent(ServicePhoto|ProjectPhoto $photo): Service|Project|null
    {
        return $photo instanceof ServicePhoto
            ? Service::withTrashed()->find($photo->service_id)
            : Project::withTrashed()->find($photo->project_id);
    }
}
