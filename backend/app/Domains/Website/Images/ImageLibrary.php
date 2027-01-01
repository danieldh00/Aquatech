<?php

namespace App\Domains\Website\Images;

use App\Domains\Website\Builder\Blocks;
use App\Domains\Website\Models\LighterPhoto;
use App\Domains\Website\Models\SiteFile;
use Illuminate\Support\Str;

/**
 * The images of the website: what was uploaded (`site_files`) and those of the old site, which are in the container of the web server
 * (frontend/website-assets/storage; their sizes are in old-files.json, WebsiteImagesTest checks that list against the files).
 */
final class ImageLibrary
{
    /** Of one image, in bytes. */
    public const int MAX_BYTES = 10_485_760;

    private const int MAX_SHOWN = 1000;

    /** @var array<string, string> What may be uploaded, with the extension it gets. No SVG: it can hold scripts. */
    private const array TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    /** @var array<string, int>|null */
    private ?array $old = null;

    /** @return list<string> Paths inside /storage/, newest first. Not a photo that has a lighter one. */
    public function paths(): array
    {
        $heavy = LighterPhoto::query()->pluck('heavy')->all();
        $all = array_unique(array_filter(
            [...SiteFile::query()->pluck('path')->all(), ...array_keys($this->old())],
            static fn (mixed $path): bool => is_string($path) && preg_match(Blocks::IMAGE, $path) === 1 && ! in_array($path, $heavy, true),
        ));
        // The names start with the time of the upload.
        rsort($all, SORT_NATURAL);

        return array_slice($all, 0, self::MAX_SHOWN);
    }

    public function has(string $path): bool
    {
        return isset($this->old()[$path]) || SiteFile::query()->where('path', $path)->exists();
    }

    /** @return array<string, int> The size in bytes of every image, by its path. */
    public function sizes(): array
    {
        /** @var array<string, int> $uploaded */
        $uploaded = SiteFile::query()->pluck('size_bytes', 'path')->all();

        return [...$this->old(), ...$uploaded];
    }

    /** @return array<string, int> The size in bytes of every file of the website, by its path such as "pdf/voorwaarden.pdf" or "storage/images/pomp.jpg". */
    public function files(): array
    {
        $files = self::listed();
        foreach (SiteFile::query()->pluck('size_bytes', 'path')->all() as $path => $size) {
            $files["storage/{$path}"] = is_int($size) ? $size : 0;
        }

        return $files;
    }

    /** In bytes; null when there is no such image. */
    public function size(string $path): ?int
    {
        return $this->old()[$path] ?? SiteFile::query()->where('path', $path)->first(['id', 'size_bytes'])?->size_bytes;
    }

    /** Takes away an uploaded image. Those of the old site stay: they are in the container of the web server. */
    public function remove(string $path): void
    {
        SiteFile::query()->where('path', $path)->delete();
    }

    /**
     * Stores an uploaded image without what a phone writes in it, such as the place where it was made.
     *
     * @return string Its path inside /storage/
     *
     * @throws ImageRefused
     */
    public function add(string $bytes, string $name): string
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw ImageRefused::because('image_too_large', 'De afbeelding is groter dan 10 MB. Maak hem kleiner en probeer het opnieuw.');
        }
        $info = @getimagesizefromstring($bytes);
        $extension = $info === false ? null : self::TYPES[$info['mime']] ?? null;
        if ($info === false || $extension === null) {
            throw ImageRefused::because('image_type', 'Dit is geen afbeelding die de website kan tonen. Kies een JPG, PNG, WebP of GIF.');
        }
        $clean = PhotoMetadata::remove($bytes);
        if ($clean === null || @getimagesizefromstring($clean) === false) {
            throw ImageRefused::because('image_damaged', 'Deze foto is beschadigd. Sla hem opnieuw op als JPG en probeer het nog eens.');
        }
        $slug = Str::limit(Str::slug(pathinfo($name, PATHINFO_FILENAME)), 100, '');
        // Not the time alone: two files with one name can arrive in the same second.
        $path = 'images/'.now()->timestamp.'_'.($slug === '' ? 'foto' : $slug).'-'.Str::lower(Str::random(4)).'.'.$extension;
        SiteFile::query()->create([
            'path' => $path, 'mime' => $info['mime'], 'size_bytes' => strlen($clean), 'content_hash' => hash('sha256', $clean), 'data' => base64_encode($clean),
        ]);

        return $path;
    }

    /** @return array<string, int> Size in bytes by path inside /storage/ */
    private function old(): array
    {
        if ($this->old === null) {
            $this->old = [];
            foreach (self::listed() as $path => $size) {
                if (str_starts_with($path, 'storage/images/')) {
                    $this->old[substr($path, strlen('storage/'))] = $size;
                }
            }
        }

        return $this->old;
    }

    /** @return array<string, int> The files that came with the old site, by their whole path. */
    private static function listed(): array
    {
        /** @var array<string, int> $sizes */
        $sizes = json_decode((string) file_get_contents(__DIR__.'/old-files.json'), true, flags: JSON_THROW_ON_ERROR);

        return $sizes;
    }
}
