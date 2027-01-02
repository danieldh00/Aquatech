<?php

namespace App\Domains\Website\Admin\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Field;
use App\Domains\Website\Builder\BuilderRefused;
use App\Domains\Website\Builder\Html;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\ProjectPhoto;
use App\Domains\Website\Models\Service;
use App\Domains\Website\Seo\SeoSuggester;
use App\Domains\Website\Seo\SeoTips;
use App\Domains\Website\Transfer\WebsiteImport;
use App\Domains\Website\WebsiteAddress;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Pages, services, projects, steps and reviews of the website (ADR 0196): the list, the form, saving and deleting. */
final readonly class ContentController
{
    public function __construct(private AuditLog $audit, private SeoTips $tips, private SeoSuggester $suggester) {}

    /** GET /api/website/content/{kind} */
    public function index(string $kind): JsonResponse
    {
        $content = ContentKind::of($kind);
        $query = $content->query();
        $content->sort($query);

        return new JsonResponse([
            'site' => WebsiteAddress::site(),
            'ready' => WebsiteImport::isDone(),
            'singular' => $content->singular(),
            'columns' => array_map(static fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys($content->columns()), array_values($content->columns())),
            'rows' => array_values($query->get(['id', ...$content->listed()])->map(static fn (Model $item): array => [
                'id' => self::id($item), 'name' => $content->name($item), 'address' => $content->address($item), 'cells' => $content->row($item),
            ])->all()),
        ]);
    }

    /** GET /api/website/content/{kind}/new: the empty form. */
    public function create(string $kind): JsonResponse
    {
        return new JsonResponse($this->form(ContentKind::of($kind), null));
    }

    /** GET /api/website/content/{kind}/{item} */
    public function show(string $kind, string $item): JsonResponse
    {
        $content = ContentKind::of($kind);

        return new JsonResponse($this->opened($kind, $item));
    }

    /** POST /api/website/content/{kind} */
    public function store(SaveContentRequest $request, string $kind): JsonResponse
    {
        WebsiteImport::mustBeDone();

        return new JsonResponse($this->save($request, $kind, $request->kind()->query()->getModel()->newInstance()), 201);
    }

    /** PUT /api/website/content/{kind}/{item} */
    public function update(SaveContentRequest $request, string $kind): JsonResponse
    {
        return new JsonResponse($this->save($request, $kind, $request->item() ?? abort(404)));
    }

    /** DELETE /api/website/content/{kind}/{item}: to the archive, so it can come back. */
    public function destroy(Request $request, string $kind, string $item): JsonResponse
    {
        $content = ContentKind::of($kind);
        $found = $content->query()->findOrFail($item);
        abort_unless($content->canDelete($found), 404);
        $found->delete();
        $this->record($request, 'website.content_deleted', $content, $found);

        return new JsonResponse(null, 204);
    }

    /** @return array<string, mixed> */
    private function save(SaveContentRequest $request, string $kind, Model $item): array
    {
        $content = $request->kind();
        $isNew = ! $item->exists;
        DB::transaction(function () use ($request, $content, $item, $isNew): void {
            $seen = $request->version();
            // Locked, so that of two people who save at once the second one is told.
            if (! $isNew && $seen !== null && $seen !== $this->form($content, $content->query()->lockForUpdate()->findOrFail(self::id($item)))['version']) {
                throw new BuilderRefused('changed_elsewhere', 'Iemand anders heeft dit intussen aangepast. Laad het opnieuw en voer je wijziging nog een keer in.', 409);
            }
            $item->forceFill($request->values())->save();
            if ($item instanceof Service || $item instanceof Project) {
                self::savePhotos($item, $request->photos());
            }
        });
        $this->record($request, $isNew ? 'website.content_added' : 'website.content_changed', $content, $item);

        return $this->opened($kind, self::id($item));
    }

    /**
     * Keeps, changes and adds the photos that were sent; the others go to the archive.
     *
     * @param  list<array{id: string|null, image: string, text: string|null}>  $photos
     */
    private static function savePhotos(Service|Project $item, array $photos): void
    {
        $known = $item->photos()->get()->keyBy('id');
        foreach ($photos as $photo) {
            $values = ['image' => $photo['image'], ...($item instanceof Project ? ['text' => $photo['text']] : [])];
            $old = $photo['id'] === null ? null : $known->pull($photo['id']);
            $old === null ? $item->photos()->create($values) : $old->forceFill($values)->save();
        }
        $known->each(static fn (Model $photo): ?bool => $photo->delete());
    }

    /** @return array<string, mixed> */
    private function form(ContentKind $content, ?Model $item): array
    {
        $fields = $content->fields();
        $values = array_combine(
            array_map(static fn (Field $field): string => $field->name, $fields),
            array_map(static fn (Field $field): ?string => $item === null ? null : $content->shown($field, $item), $fields),
        );
        $photos = $item instanceof Service || $item instanceof Project ? array_values($item->photos()->get()->map(static fn (Model $photo): array => [
            'id' => self::id($photo), 'image' => $photo->getAttribute('image'), 'text' => $photo instanceof ProjectPhoto && $photo->text !== null ? Html::clean($photo->text) : null,
        ])->all()) : [];

        return [
            'id' => $item === null ? null : self::id($item),
            'name' => $item === null ? null : $content->name($item),
            'singular' => $content->singular(),
            'address' => $item === null ? null : $content->address($item),
            'site' => WebsiteAddress::site(),
            'can_delete' => $item !== null && $content->canDelete($item),
            'fields' => array_map(static fn (Field $field): array => $field->toArray($item !== null && $content->locked($field)), $fields),
            'values' => $values,
            'photo_texts' => $content->photos(),
            'photos' => $photos,
            // Goes back with a save, see save().
            'version' => $item === null ? null : hash('sha256', json_encode([$values, $photos], JSON_THROW_ON_ERROR)),
            'builder' => null,
            'seo' => null,
            ...($item === null ? [] : $content->extra($item)),
        ];
    }

    /** @return array<string, mixed> The form with the tips about what is saved; null for content without a page of its own. */
    private function opened(string $kind, string $id): array
    {
        $content = ContentKind::of($kind);
        $tips = $this->tips->for("{$kind}:{$id}");

        return [
            ...$this->form($content, $content->query()->findOrFail($id)),
            // `ai` is null when AI has nothing to add, and false as long as it has no key.
            'seo' => $tips === null ? null : ['tips' => $tips, 'ai' => $this->suggester->offer("{$kind}:{$id}")],
        ];
    }

    private function record(Request $request, string $event, ContentKind $content, Model $item): void
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->audit->record($event, $actor->id, ['part' => $content->singular(), 'name' => $content->name($item)]);
    }

    private static function id(Model $item): string
    {
        $id = $item->getKey();

        return is_string($id) ? $id : '';
    }
}
