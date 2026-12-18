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
        $articles = [];
        foreach (is_array($decoded['articles'] ?? null) ? $decoded['articles'] : [] as $article) {
            if (is_array($article)) {
                $article['sub_values'] = (object) (is_array($article['sub_values'] ?? null) ? $article['sub_values'] : []);
                $articles[] = $article;
            }
        }
        $inProcess = [...$decoded, 'articles' => $articles];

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
        $products = is_array($catalogue['products'] ?? null) ? $catalogue['products'] : [];
        foreach ($products as $product) {
            if (! is_array($product) || ! is_array($product['subItems'] ?? null) || $product['subItems'] === []) {
                continue;
            }
            $productLabels = [];
            foreach ($product['subItems'] as $subItem) {
                $productLabels[] = is_array($subItem) && is_string($subItem['label'] ?? null) ? $subItem['label'] : '';
            }
            $labels[is_string($product['slug'] ?? null) ? $product['slug'] : ''] = $productLabels;
        }

        return $labels;
    }
}
