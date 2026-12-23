<?php

namespace Tests\Unit\Webshop;

use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use Tests\TestCase;

/**
 * The block "Populaire producten" of the start page: products with a picture, chosen after the pictures of the feed are
 * on the products (Melding: TAK-0392; before that the choice was always empty).
 */
final class ShopFeaturedProductsTest extends TestCase
{
    public function test_the_products_with_a_picture_are_featured_with_their_price(): void
    {
        /** @var array{catalogues: list<array{feed: array<string, mixed>, menu: int}>, trees: list<list<array<string, mixed>>>} $golden */
        $golden = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), true, 512, JSON_THROW_ON_ERROR);
        $filled = 0;
        foreach ($golden['catalogues'] as $case) {
            $catalogue = ShopCatalogue::build($case['feed'], $golden['trees'][$case['menu']]);
            $withPicture = array_filter($catalogue['products'], static fn (array $product): bool => ($product['image'] ?? '') !== '');
            $this->assertSame($withPicture === [], $catalogue['featured'] === []);
            foreach ($catalogue['featured'] as $product) {
                $this->assertNotSame('', $product['image']);
                $this->assertContains($product, $catalogue['products'], 'the same product, with the prices of the feed');
                $filled++;
            }
        }
        $this->assertGreaterThan(0, $filled);
    }
}
