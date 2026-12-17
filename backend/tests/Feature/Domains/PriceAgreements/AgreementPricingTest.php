<?php

namespace Tests\Feature\Domains\PriceAgreements;

use App\Domains\Articles\Article;
use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\CustomerPriceAgreement;
use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroupRule;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * The shop prices a business customer with its Prijsafspraken (ADR 0150, Melding: TAK-0043): custom agreement over
 * the group, a surcharge without any visible discount or promo, "Geen klantkorting", tier and packaging.
 */
final class AgreementPricingTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
    }

    private function group(string $name): PriceGroup
    {
        $found = PriceGroup::query()->where('name', $name)->first();
        $this->assertInstanceOf(PriceGroup::class, $found);

        return $found;
    }

    private function rule(PriceGroup $group, string $categoryId, int $adjustmentBp): void
    {
        $rule = new PriceGroupRule;
        $rule->forceFill(['price_group_id' => $group->id, 'category_id' => $categoryId, 'adjustment_bp' => $adjustmentBp])->save();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function agreement(string $customerId, array $fields): void
    {
        $agreement = new CustomerPriceAgreement;
        $agreement->forceFill(['customer_id' => $customerId, ...$fields])->save();
    }

    /**
     * @param  list<array{code: string, qty: int}>  $lines
     * @return array<string, array<string, mixed>> the priced lines by code
     */
    private function prices(string $customerId, array $lines): array
    {
        $response = $this->postJson('/api/shop/prices', ['customer_id' => $customerId, 'lines' => $lines], $this->customerSession(Customer::query()->findOrFail($customerId)))->assertOk();
        $byCode = [];
        foreach ((array) $response->json('lines') as $line) {
            $this->assertIsArray($line);
            $code = $line['code'] ?? null;
            $this->assertIsString($code);
            $typed = [];
            foreach ($line as $key => $value) {
                $typed[(string) $key] = $value;
            }
            $byCode[$code] = $typed;
        }

        return $byCode;
    }

    public function test_custom_agreement_wins_over_the_group_and_the_group_over_normal(): void
    {
        $beregening = $this->category('Beregening');
        $sproeiers = $this->category('Sproeiers', $beregening);
        $overig = $this->category('Overig');
        $this->shopArticle('WC-5915', 1697, ['category_id' => $sproeiers->id]);
        $this->shopArticle('WC-5919', 329, ['category_id' => $sproeiers->id]);
        $this->shopArticle('OV-1', 1000, ['category_id' => $overig->id]);
        $group = $this->group('Installateur M');
        $this->rule($group, $beregening->id, -1500);
        $customer = $this->customer('zakelijk', ['company_name' => 'Bouwbedrijf', 'price_group_id' => $group->id]);
        $article = Article::query()->where('code', 'WC-5915')->firstOrFail();
        $this->agreement($customer->id, ['article_id' => $article->id, 'kind' => 'netto', 'net_price_cents' => 1250, 'valid_until' => '2099-03-31']);

        $lines = $this->prices($customer->id, [['code' => 'WC-5915', 'qty' => 1], ['code' => 'WC-5919', 'qty' => 2], ['code' => 'OV-1', 'qty' => 1]]);

        $this->assertSame(1250, $lines['WC-5915']['unit_excl_cents']);
        $this->assertSame('klant', $lines['WC-5915']['discount_source']);
        // Inherited from Beregening: 3,29 - 15% = 2,80.
        $this->assertSame(280, $lines['WC-5919']['unit_excl_cents']);
        $this->assertSame(329, $lines['WC-5919']['list_excl_cents']);
        $this->assertSame('categorie', $lines['WC-5919']['discount_source']);
        $this->assertSame(560, $lines['WC-5919']['line_excl_cents']);
        $this->assertSame(1000, $lines['OV-1']['unit_excl_cents']);
        $this->assertNull($lines['OV-1']['discount_source']);
    }

    public function test_a_surcharge_shows_as_the_plain_price_also_during_a_promo(): void
    {
        $beregening = $this->category('Beregening');
        $this->shopArticle('WC-5919', 329, ['category_id' => $beregening->id], ['promo_kind' => 'pct', 'promo_value' => -2000]);
        $group = $this->group('Basis');
        $group->forceFill(['name' => 'Installatieservice'])->save();
        $this->rule($group, $beregening->id, 1000);
        $customer = $this->customer('zakelijk', ['company_name' => 'Service', 'price_group_id' => $group->id]);

        $line = $this->prices($customer->id, [['code' => 'WC-5919', 'qty' => 1]])['WC-5919'];

        $this->assertSame(362, $line['unit_excl_cents']);
        $this->assertSame(362, $line['list_excl_cents']);
        $this->assertSame(0, $line['discount_bp']);
        $this->assertNull($line['discount_source']);
        $this->assertNull($line['promo']);
    }

    public function test_no_customer_discount_blocks_group_discounts_but_not_surcharges(): void
    {
        $category = $this->category('Pompen');
        $this->shopArticle('NET-1', 10000, ['category_id' => $category->id, 'no_customer_discount' => true]);
        $discount = $this->group('Installateur S');
        $this->rule($discount, $category->id, -1000);
        $surcharge = $this->group('Installateur L');
        $this->rule($surcharge, $category->id, 500);
        $withDiscount = $this->customer('zakelijk', ['company_name' => 'A', 'price_group_id' => $discount->id]);
        $withSurcharge = $this->customer('zakelijk', ['company_name' => 'B', 'price_group_id' => $surcharge->id]);

        $this->assertSame(10000, $this->prices($withDiscount->id, [['code' => 'NET-1', 'qty' => 1]])['NET-1']['unit_excl_cents']);
        $this->assertSame(10500, $this->prices($withSurcharge->id, [['code' => 'NET-1', 'qty' => 1]])['NET-1']['unit_excl_cents']);
    }

    public function test_packaging_and_tier_with_agreements(): void
    {
        $category = $this->category('Leidingen');
        $article = $this->shopArticle('PE-20', 200, ['category_id' => $category->id],
            ['price_tiers' => [['min_qty' => 100, 'discount_bp' => 2000]]]);
        $this->packaging($article, 'ROL', 50);
        $group = $this->group('Groothandel');
        $this->rule($group, $category->id, -1000);
        $customer = $this->customer('zakelijk', ['company_name' => 'G', 'wholesale' => true, 'price_group_id' => $group->id]);

        $lines = $this->prices($customer->id, [['code' => 'PE-20', 'qty' => 10], ['code' => 'PE-20@ROL', 'qty' => 1]]);
        // Packaging: 10% off its gross price (50 x 2,00).
        $this->assertSame(9000, $lines['PE-20@ROL']['unit_excl_cents']);
        // Below the tier: the group price.
        $this->assertSame(180, $lines['PE-20']['unit_excl_cents']);
        // From 100 pieces the tier (20%) is lower than the group (10%): lowest wins, never added up.
        $tier = $this->prices($customer->id, [['code' => 'PE-20', 'qty' => 100]])['PE-20'];
        $this->assertSame(160, $tier['unit_excl_cents']);
        $this->assertSame('staffel', $tier['discount_source']);
    }

    public function test_private_customer_and_guest_never_get_agreements(): void
    {
        $category = $this->category('Beregening');
        $this->shopArticle('WC-1', 1000, ['category_id' => $category->id]);
        $group = $this->group('Installateur M');
        $this->rule($group, $category->id, -5000);
        $private = $this->customer('particulier', ['price_group_id' => $group->id]);

        $this->assertSame(1210, $this->prices($private->id, [['code' => 'WC-1', 'qty' => 1]])['WC-1']['unit_incl_cents']);
    }
}
