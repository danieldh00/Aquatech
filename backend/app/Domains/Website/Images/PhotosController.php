<?php

namespace App\Domains\Website\Images;

use App\Domains\Audit\AuditLog;
use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Field;
use App\Domains\Website\Builder\Layouts;
use App\Domains\Website\Models\LighterPhoto;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\ProjectPhoto;
use App\Domains\Website\Seo\Rules;
use App\Domains\Website\Seo\WebsiteAi;
use App\Domains\Website\Transfer\WebsiteImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The tab Afbeeldingen: every photo with the pages where a visitor sees it, its alt text, and making it lighter. */
final readonly class PhotosController
{
    public function __construct(private ImageLibrary $library, private PhotoPlaces $places, private LighterPhotos $lighter, private AuditLog $audit) {}

    /** GET /api/website/photos */
    public function index(WebsiteAi $ai): JsonResponse
    {
        $places = $this->places->all();
        $sizes = $this->library->sizes();
        $originals = LighterPhotos::originals();
        // The library leaves out the originals. One that was put back is on a page, and then its lighter one is not needed.
        $away = array_keys(array_filter($originals, static fn (string $original, string $lighter): bool => isset($places[$original]) && ! isset($places[$lighter]), ARRAY_FILTER_USE_BOTH));
        $paths = array_values(array_diff(array_unique([...array_keys($places), ...$this->library->paths()]), $away));

        return new JsonResponse(['ai' => $ai->isReady(), 'photos' => array_map(static fn (string $path): array => [
            'path' => $path,
            'size' => $sizes[$path] ?? null,
            'original_size' => isset($originals[$path]) ? $sizes[$originals[$path]] ?? null : null,
            'heavy' => Rules::isLarge($sizes[$path] ?? null),
            'pages' => array_values($places[$path] ?? []),
        ], $paths)]);
    }

    /** PUT /api/website/photos/alt: for all texts of one page, service or project. */
    public function describe(DescribePhotoRequest $request): JsonResponse
    {
        $kind = ContentKind::of($request->string('kind')->toString());
        $id = $request->string('id')->toString();
        $path = $request->string('path')->toString();
        $alt = $request->alt();

        $item = DB::transaction(static function () use ($kind, $id, $path, $alt): Model {
            $item = $kind->query()->lockForUpdate()->findOrFail($id);
            $fields = array_filter($kind->fields(), static fn (Field $field): bool => $field->type === 'html');
            self::change($item, array_column($fields, 'name'), $path, $alt);
            if ($item instanceof Page) {
                Layouts::describePhoto($item, $path, $alt);
            }
            if ($item instanceof Project) {
                $item->photos()->lockForUpdate()->get()->each(static fn (ProjectPhoto $photo) => self::change($photo, ['text'], $path, $alt));
            }

            return $item;
        });
        $this->record($request, 'website.image_described', ['part' => $kind->singular(), 'name' => $kind->name($item), 'image' => $path]);

        return new JsonResponse(['alt' => $alt]);
    }

    /** POST /api/website/photos/lighter: shows the lighter version that the browser made everywhere. */
    public function lighten(LightenPhotoRequest $request): JsonResponse
    {
        WebsiteImport::mustBeDone();
        $path = $request->photoPath();
        $photo = $request->photo();
        $size = $this->library->size($path) ?? abort(404);
        if (LighterPhoto::query()->where('lighter', $path)->exists() || $photo->getSize() >= $size) {
            throw ValidationException::withMessages(['photo' => 'Deze foto kan niet lichter.']);
        }
        $lighter = $this->lighter->use($path, (string) $photo->get())->lighter;
        $this->record($request, 'website.image_lightened', ['name' => $path, 'image' => $lighter]);

        return new JsonResponse(['path' => $lighter]);
    }

    /** POST /api/website/photos/original: shows the original again. */
    public function putBack(PhotoPathRequest $request): JsonResponse
    {
        $pair = LighterPhoto::query()->where('lighter', $request->photoPath())->firstOrFail();
        $this->lighter->putBack($pair);
        $this->record($request, 'website.image_put_back', ['name' => $pair->heavy]);

        return new JsonResponse(['path' => $pair->heavy]);
    }

    /** @param  list<string>  $fields */
    private static function change(Model $item, array $fields, string $path, string $alt): void
    {
        foreach ($fields as $field) {
            $text = $item->getAttribute($field);
            if (is_string($text)) {
                $item->setAttribute($field, TextPhotos::describe($text, $path, $alt));
            }
        }
        // Also saving nothing clears the kept pages.
        if ($item->isDirty()) {
            $item->save();
        }
    }

    /** @param  array<string, string>  $details */
    private function record(Request $request, string $event, array $details): void
    {
        /** @var User $user */
        $user = $request->user();
        $this->audit->record($event, $user->id, $details);
    }
}
