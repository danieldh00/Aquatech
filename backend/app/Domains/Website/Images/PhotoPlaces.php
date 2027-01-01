<?php

namespace App\Domains\Website\Images;

use App\Domains\Website\Seo\ContentPages;

/**
 * Where a visitor sees every photo of the website, also inside a text.
 *
 * @phpstan-type Place array{kind: string, id: string, label: string, places: list<string>, alt: string|null, no_alt: bool}
 */
final readonly class PhotoPlaces
{
    public function __construct(private ContentPages $content) {}

    /** @return array<string, array<string, Place>> By the path of the photo and the key of the page; `alt` is null for a photo that is in no text. */
    public function all(): array
    {
        $places = [];
        foreach ($this->content->all() as $page) {
            $add = static function (string $path, string $place, ?string $alt) use (&$places, $page): void {
                $known = $places[$path][$page->key()] ?? ['kind' => $page->kind, 'id' => $page->id, 'label' => $page->label, 'places' => [], 'alt' => null, 'no_alt' => false];
                $known['places'] = array_values(array_unique([...$known['places'], $place]));
                if ($alt !== null) {
                    $known['alt'] = ($known['alt'] ?? '') === '' ? $alt : $known['alt'];
                    $known['no_alt'] = $known['no_alt'] || $alt === '';
                }
                $places[$path][$page->key()] = $known;
            };
            foreach ($page->texts as ['place' => $place, 'html' => $html]) {
                foreach (TextPhotos::in($html) as ['path' => $path, 'alt' => $alt]) {
                    $add($path, $place, $alt);
                }
            }
            foreach ($page->images as ['place' => $place, 'path' => $path]) {
                $add($path, $place, null);
            }
        }

        return $places;
    }
}
