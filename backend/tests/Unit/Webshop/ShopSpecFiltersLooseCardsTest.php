<?php

namespace Tests\Unit\Webshop;

use App\Domains\Webshop\Storefront\Models\ShopSpecFilters;
use PHPUnit\Framework\TestCase;

/**
 * With an active specification filter each fitting subartikel is a card of its own, next to the others of its
 * artikelgroep; without a filter the group card stays (Melding: TAK-0340).
 */
final class ShopSpecFiltersLooseCardsTest extends TestCase
{
    private const string CATEGORY = 'cat-1';

    /** @return array<string, mixed> */
    private static function specs(): array
    {
        return [
            'attributes' => [['key' => 'kleur', 'name' => 'Kleur', 'type' => 'keuze', 'unit' => '', 'choices' => ['Zwart', 'Groen']]],
            'filters' => [self::CATEGORY => [['key' => 'kleur', 'mode' => 'list', 'step' => 0, 'position' => 0]]],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function products(): array
    {
        $sub = static fn (string $code, string $label, float $price): array => ['code' => $code, 'name' => 'Slang '.$label, 'label' => $label, 'slug' => 'slang-'.$code, 'image' => '', 'inStock' => true, 'priceIncl' => $price];

        return [
            ['code' => 'SL', 'name' => 'Slang', 'slug' => 'slang', 'image' => 'slang.jpg', 'attributeName' => 'Lengte', 'subItems' => [$sub('SL.10', '10 m', 5.0), $sub('SL.20', '20 m', 9.0), $sub('SL.30', '30 m', 12.0)]],
            ['code' => 'LOS', 'name' => 'Los artikel', 'slug' => 'los', 'image' => '', 'inStock' => true, 'priceIncl' => 3.0],
        ];
    }

    /** @return callable(string): ?array<string, mixed> */
    private static function articles(): callable
    {
        $values = ['SL.10' => 'Zwart', 'SL.20' => 'Groen', 'SL.30' => 'Zwart', 'LOS' => 'Zwart'];

        return static fn (string $code): ?array => isset($values[$code]) ? ['code' => $code, 'spec_values' => ['kleur' => [$values[$code]]], 'spec_category_id' => self::CATEGORY] : null;
    }

    public function test_a_filter_turns_each_fitting_subartikel_into_its_own_card(): void
    {
        $result = ShopSpecFilters::apply(self::products(), self::specs(), self::articles(), ['f-kleur' => 'Zwart']);

        $cards = $result['products'];
        $this->assertSame(['SL.10', 'SL.30', 'LOS'], array_column($cards, 'code'));
        $this->assertSame(['Slang 10 m', 'Slang 30 m', 'Los artikel'], array_column($cards, 'name'));
        // The card links to the artikelgroep with ?v=<code>, not to the page of the subartikel.
        $this->assertSame('slang', $cards[0]['slug']);
        $this->assertSame('SL.10', $cards[0]['variantCode']);
        $this->assertSame(5.0, $cards[0]['priceIncl']);
        $this->assertSame('slang.jpg', $cards[0]['image']);
        $this->assertArrayNotHasKey('subItems', $cards[0]);
        $this->assertArrayNotHasKey('variantCode', $cards[2]);
        $this->assertNotNull($result['model']);
        $this->assertSame(3, $result['model']['resultCount']);
    }

    /** The customer types what is needed; what has it within its range fits (Melding: TAK-0640). */
    public function test_a_range_filter_finds_what_contains_the_needed_number(): void
    {
        $specs = [
            'attributes' => [['key' => 'debiet', 'name' => 'Min - max debiet', 'type' => 'bereik', 'unit' => 'liter per uur', 'choices' => []]],
            'filters' => [self::CATEGORY => [['key' => 'debiet', 'mode' => 'contains', 'step' => null, 'position' => 0]]],
        ];
        $values = ['SL.10' => ['1800', '5400'], 'SL.20' => ['6000', '9000'], 'SL.30' => ['3000'], 'LOS' => ['500', '3000']];
        $articles = static fn (string $code): ?array => isset($values[$code]) ? ['code' => $code, 'spec_values' => ['debiet' => $values[$code]], 'spec_category_id' => self::CATEGORY] : null;
        foreach (['3000' => ['SL.10', 'SL.30', 'LOS'], '3.000' => ['SL.10', 'SL.30', 'LOS'], '1800' => ['SL.10', 'LOS'], '5400' => ['SL.10'], '5400,5' => [], '9000' => ['SL.20']] as $typed => $expected) {
            $result = ShopSpecFilters::apply(self::products(), $specs, $articles, ['f-debiet' => (string) $typed]);
            $this->assertSame($expected, array_column($result['products'], 'code'), (string) $typed);
        }
        foreach (['', 'veel', ['3000']] as $typed) {
            $this->assertSame(['SL', 'LOS'], array_column(ShopSpecFilters::apply(self::products(), $specs, $articles, ['f-debiet' => $typed])['products'], 'code'));
        }

        $model = ShopSpecFilters::apply(self::products(), $specs, $articles, ['f-debiet' => '3.000'])['model'];
        $this->assertNotNull($model);
        $json = json_decode(json_encode($model, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);
        $this->assertSame(['contains', 'f-debiet', '3000', '500', '9.000'], [data_get($json, 'groups.0.kind'), data_get($json, 'groups.0.fieldName'), data_get($json, 'groups.0.value'), data_get($json, 'groups.0.min'), data_get($json, 'groups.0.max')]);
        $this->assertSame('Min - max debiet 3.000 liter per uur', data_get($json, 'chips.0.label'));
    }

    public function test_without_a_chosen_filter_the_group_card_stays(): void
    {
        $result = ShopSpecFilters::apply(self::products(), self::specs(), self::articles(), []);

        $this->assertSame(['SL', 'LOS'], array_column($result['products'], 'code'));
        $subItems = $result['products'][0]['subItems'] ?? [];
        $this->assertIsArray($subItems);
        $this->assertCount(3, $subItems);
        $this->assertNotNull($result['model']);
        $this->assertSame(2, $result['model']['resultCount']);
    }

    public function test_a_group_without_a_fitting_subartikel_disappears(): void
    {
        $result = ShopSpecFilters::apply(self::products(), self::specs(), self::articles(), ['f-kleur' => 'Groen']);

        $this->assertSame(['SL.20'], array_column($result['products'], 'code'));
    }

    public function test_the_stock_and_price_filters_count_per_subartikel_card(): void
    {
        $products = self::products();
        /** @var list<array<string, mixed>> $subItems */
        $subItems = $products[0]['subItems'];
        $subItems[2]['inStock'] = false;
        $products[0] = [...$products[0], 'subItems' => $subItems, 'inStock' => true, 'priceIncl' => 5.0];
        $codes = static fn (array $query, callable $fits): array => array_column(ShopSpecFilters::apply($products, self::specs(), self::articles(), $query, $fits)['products'], 'code');
        $inStock = static fn (array $product): bool => $product['inStock'] === true;
        $from = static fn (float $min): callable => static fn (array $product): bool => $product['priceIncl'] >= $min;

        // SL.30 is out of stock, although its artikelgroep is not.
        $this->assertSame(['SL.10', 'LOS'], $codes(['f-kleur' => 'Zwart'], $inStock));
        // SL.20 (9.00) fits "from 8", although the cheapest of its artikelgroep (5.00) does not.
        $this->assertSame(['SL.20'], $codes(['f-kleur' => 'Groen'], $from(8.0)));
        // Without a specification filter the artikelgroep is judged as a whole.
        $this->assertSame(['SL', 'LOS'], $codes([], $inStock));
        $this->assertSame([], $codes([], $from(8.0)));
    }
}
