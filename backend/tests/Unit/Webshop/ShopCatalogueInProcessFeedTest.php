<?php

namespace Tests\Unit\Webshop;

use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use Tests\TestCase;

/**
 * The catalogue built from the feed as CatalogueFeed::build gives it in-process, with `sub_values` as an object, gives
 * the same variants as the feed decoded from JSON (Melding: TAK-0196: the dropdown showed article codes).
 */
final class ShopCatalogueInProcessFeedTest extends TestCase
{
    public function test_the_variant_dropdown_shows_the_option_values_for_an_object_sub_values(): void
    {
        /** @var array{feeds: list<array<string, mixed>>} $golden */
        $golden = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen-producten.json'), true, 512, JSON_THROW_ON_ERROR);
        $decoded = $golden['feeds'][0];
        $inProcess = $decoded;
        $inProcess['articles'] = array_map(static function (array $article): array {
            $article['sub_values'] = (object) ($article['sub_values'] ?? []);

            return $article;
        }, $decoded['articles']);

        $expected = $this->labels(ShopCatalogue::build($decoded, []));
        $this->assertNotSame([], $expected, 'the fixture has a main product with variants');
        $this->assertSame($expected, $this->labels(ShopCatalogue::build($inProcess, [])));
    }

    /**
     * The label of every variant per main product.
     *
     * @param  array<string, mixed>  $catalogue
     * @return array<string, list<string>>
     */
    private function labels(array $catalogue): array
    {
        $labels = [];
        foreach ((array) $catalogue['products'] as $product) {
            if (is_array($product) && is_array($product['subItems'] ?? null) && $product['subItems'] !== []) {
                $labels[(string) $product['slug']] = array_map(static fn (mixed $subItem): string => is_array($subItem) ? (string) $subItem['label'] : '', $product['subItems']);
            }
        }

        return $labels;
    }
}
