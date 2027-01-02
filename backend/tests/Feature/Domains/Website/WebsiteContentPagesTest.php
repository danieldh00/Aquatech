<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Pages\RichHtml;
use App\Domains\Website\Seo\ContentPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** The list of pages with their texts and photos is the same as what visitors see (Melding: TAK-0635). */
final class WebsiteContentPagesTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    public function test_it_has_exactly_the_texts_and_images_that_the_website_shows(): void
    {
        $site = app(DatabasePages::class);
        foreach (app(ContentPages::class)->all() as $page) {
            if ($page->path === null || $page->shows !== null) {
                continue;
            }
            $shown = $site->find(ltrim($page->path, '/'));
            $this->assertNotNull($shown, $page->path);
            // Shared parts, fixed words of a template and the images of the homepage on a location page.
            $props = array_diff_key($shown->props, array_flip(['services', 'projects', 'reviews', 'steps', 'pages', 'formTitle']));
            if (is_array($props['specialities'] ?? null)) {
                unset($props['specialities']['title']);
            }
            [$texts, $images] = $this->flatten($props);

            $ownTexts = [$this->plain($page->heading), ...array_map(fn (array $text): string => $this->plain($text['html']), $page->texts)];
            $this->assertSame($this->sorted($texts), $this->sorted($ownTexts), $page->path);
            $ownImages = array_map(static fn (array $image): string => "/storage/{$image['path']}", $page->images);
            if ($shown->component !== 'LocationPage') {
                $this->assertSame($this->sorted(array_unique($images)), $this->sorted(array_unique($ownImages)), $page->path);
            }
            $this->assertSame($shown->seo['title'], $page->title ?? DatabasePages::DEFAULT_TITLE);
            $this->assertSame($shown->seo['description'], $page->description);
        }
    }

    /**
     * @param  array<mixed>  $props
     * @return array{list<string>, list<string>} Texts and images
     */
    private function flatten(array $props): array
    {
        $texts = $images = [];
        array_walk_recursive($props, function (mixed $value) use (&$texts, &$images): void {
            if ($value instanceof RichHtml) {
                $texts[] = $this->plain($value->html);
            } elseif (is_string($value) && str_starts_with($value, '/storage/')) {
                $images[] = $value;
            } elseif (is_string($value)) {
                $texts[] = $this->plain($value);
            }
        });

        return [$texts, $images];
    }

    private function plain(string $html): string
    {
        return trim((string) preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * @param  array<string>  $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        $values = array_values(array_filter($values, static fn (string $value): bool => $value !== ''));
        sort($values);

        return $values;
    }
}
