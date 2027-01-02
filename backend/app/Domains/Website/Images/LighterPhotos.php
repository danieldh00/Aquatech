<?php

namespace App\Domains\Website\Images;

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Builder\Layouts;
use App\Domains\Website\Models\LighterPhoto;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\ProjectPhoto;
use App\Domains\Website\Models\ServicePhoto;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Shows a lighter WebP in place of a photo that is too heavy. The browser of the user makes that one, so a photo of any size costs this
 * server nothing. The original stays, with its address: other sites can link to it, an item in the archive can still show it, and it can
 * be put back.
 */
final readonly class LighterPhotos
{
    public function __construct(private ImageLibrary $library, private Tenancy $tenancy) {}

    /**
     * Shows the lighter photo wherever the original is. A photo gets one only once: after that the same file is used again.
     *
     * @throws ImageRefused
     */
    public function use(string $original, string $bytes): LighterPhoto
    {
        return DB::transaction(function () use ($original, $bytes): LighterPhoto {
            // One at a time, or two clicks make two files.
            DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ["website lighter {$this->tenancy->id()} {$original}"]);
            $pair = LighterPhoto::query()->firstWhere('heavy', $original)
                ?? LighterPhoto::query()->create(['heavy' => $original, 'lighter' => $this->library->add($bytes, self::name($original))]);
            self::replace($original, $pair->lighter);

            return $pair;
        });
    }

    public function putBack(LighterPhoto $pair): void
    {
        DB::transaction(static fn () => self::replace($pair->lighter, $pair->heavy));
    }

    /** @return array<string, string> The original by the lighter one */
    public static function originals(): array
    {
        $originals = [];
        foreach (LighterPhoto::query()->get() as $pair) {
            $originals[$pair->lighter] = $pair->heavy;
        }

        return $originals;
    }

    /** "images/1700000000_tuin-a1b2.jpg": tuin-a1b2.webp. */
    private static function name(string $path): string
    {
        return preg_replace('/^\d+_/', '', pathinfo($path, PATHINFO_FILENAME)).'.webp';
    }

    /** In every image field, text and page of the page builder, drafts too. */
    private static function replace(string $from, string $to): void
    {
        foreach (array_keys(ContentKind::ALL) as $name) {
            $kind = ContentKind::of($name);
            $fields = [];
            foreach ($kind->fields() as $field) {
                if (in_array($field->type, ['image', 'html'], true)) {
                    $fields[] = $field->name;
                }
            }
            if ($fields !== []) {
                self::replaceIn($kind->query(), $fields, $from, $to);
            }
        }
        self::replaceIn(ServicePhoto::query(), ['image'], $from, $to);
        self::replaceIn(ProjectPhoto::query(), ['image', 'text'], $from, $to);
        Page::withDrafts()->whereHas('layout')->orderBy('id')->get(['id'])
            ->each(static fn (Page $page) => Layouts::replacePhoto($page, $from, $to));
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $fields
     */
    private static function replaceIn(Builder $query, array $fields, string $from, string $to): void
    {
        $change = static function (Model $item) use ($fields, $from, $to): Model {
            foreach ($fields as $field) {
                $value = $item->getAttribute($field);
                if (is_string($value)) {
                    $item->setAttribute($field, TextPhotos::replace($value, $from, $to));
                }
            }

            return $item;
        };
        foreach ((clone $query)->orderBy('id')->get() as $item) {
            // Only what shows the photo is locked and read again, in case somebody is saving it.
            if ($change($item)->isDirty()) {
                $fresh = (clone $query)->lockForUpdate()->find($item->getKey());
                if ($fresh instanceof Model && $change($fresh)->isDirty()) {
                    $fresh->save();
                }
            }
        }
    }
}
