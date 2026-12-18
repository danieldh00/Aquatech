<?php

namespace Tests\Feature\Domains\PriceAgreements;

use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroupRule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Migration 0551 moves the old business discounts into Prijsafspraken (ADR 0150, Melding: TAK-0043) so every business
 * customer keeps its price: category discounts into Basis, a fixed wholesale discount into "Groothandel X%".
 */
final class ConvertBusinessDiscountsTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    private function convert(): void
    {
        $migration = require database_path('migrations/0551_convert_business_discounts_to_price_groups.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
    }

    /**
     * @return array<string, int> adjustment by category id
     */
    private function rulesOf(string $groupId): array
    {
        $rules = [];
        foreach (PriceGroupRule::query()->where('price_group_id', $groupId)->get(['category_id', 'adjustment_bp']) as $rule) {
            $rules[$rule->category_id] = $rule->adjustment_bp;
        }

        return $rules;
    }

    public function test_business_customers_keep_their_discounts_as_price_groups(): void
    {
        $beregening = $this->category('Beregening');
        $sproeiers = $this->category('Sproeiers', $beregening);
        $pompen = $this->category('Pompen');
        $this->categoryDiscount($sproeiers, 1000);
        $this->categoryDiscount($pompen, 1500);
        $plain = $this->customer('zakelijk', ['company_name' => 'A']);
        $wholesale = $this->customer('zakelijk', ['company_name' => 'B', 'wholesale' => true, 'wholesale_discount_bp' => 1250]);
        $private = $this->customer('particulier');
        $installer = PriceGroup::query()->where('name', 'Installateur M')->firstOrFail();
        $assigned = $this->customer('zakelijk', ['company_name' => 'C', 'price_group_id' => $installer->id]);

        $this->convert();

        $basis = PriceGroup::query()->where('name', 'Basis')->firstOrFail();
        $this->assertEqualsCanonicalizing([$sproeiers->id => -1000, $pompen->id => -1500], $this->rulesOf($basis->id));
        $this->assertSame($basis->id, Customer::query()->findOrFail($plain->id)->price_group_id);

        $groothandel = PriceGroup::query()->where('name', 'Groothandel 12,5%')->firstOrFail();
        // 12,5% on every main category, a higher category discount wins, a lower one becomes 12,5%.
        $this->assertEqualsCanonicalizing([$beregening->id => -1250, $pompen->id => -1500, $sproeiers->id => -1250], $this->rulesOf($groothandel->id));
        $this->assertSame($groothandel->id, Customer::query()->findOrFail($wholesale->id)->price_group_id);

        $this->assertNull(Customer::query()->findOrFail($private->id)->price_group_id);
        $this->assertSame($installer->id, Customer::query()->findOrFail($assigned->id)->price_group_id);

        // Running it again changes nothing.
        $this->convert();
        $this->assertSame(2, PriceGroupRule::query()->where('price_group_id', $basis->id)->count());
        $this->assertSame(1, PriceGroup::query()->where('name', 'Groothandel 12,5%')->count());
    }
}
