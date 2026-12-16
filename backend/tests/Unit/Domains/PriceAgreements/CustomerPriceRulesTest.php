<?php

namespace Tests\Unit\Domains\PriceAgreements;

use App\Domains\PriceAgreements\Adjustment;
use App\Domains\PriceAgreements\CustomerPriceRules;
use App\Domains\PriceAgreements\Resolution;
use Tests\TestCase;

/**
 * The pure Prijsafspraken rules (ADR 0150): priority, inheritance, "Geen klantkorting", and settling against the
 * private promo price and the wholesale tier. Examples from the request (Melding: TAK-0043).
 */
final class CustomerPriceRulesTest extends TestCase
{
    /** @var array<string, array{parent_id: string|null}> Beregening > Sproeiers > Pop-up; Leidingen; Overig */
    private const array CATEGORIES = [
        'beregening' => ['parent_id' => null],
        'sproeiers' => ['parent_id' => 'beregening'],
        'popup' => ['parent_id' => 'sproeiers'],
        'leidingen' => ['parent_id' => null],
        'overig' => ['parent_id' => null],
    ];

    /**
     * Installateur M: Beregening -15%, Leidingen -18%, Overig -5%.
     *
     * @param  array<string, array{adjustment: Adjustment, id: string}>  $categoryAgreements
     * @param  array<string, array{adjustment: Adjustment, id: string}>  $articleAgreements
     */
    private function installerM(array $categoryAgreements = [], array $articleAgreements = []): CustomerPriceRules
    {
        return new CustomerPriceRules(self::CATEGORIES, ['beregening' => -1500, 'leidingen' => -1800, 'overig' => -500], $categoryAgreements, $articleAgreements);
    }

    /** @return array{adjustment: Adjustment, id: string} */
    private static function agreement(Adjustment $adjustment, string $id = 'a1'): array
    {
        return ['adjustment' => $adjustment, 'id' => $id];
    }

    public function test_group_rule_is_inherited_by_sub_categories(): void
    {
        $resolution = $this->installerM()->resolve('wc5919', 'popup', false, null);

        $this->assertSame(Resolution::GROUP, $resolution->source);
        $this->assertSame('beregening', $resolution->categoryId);
        // WC-5919 gross 3,29 at -15% = 2,80 (2,7965 rounded).
        $this->assertSame(['price_cents' => 280, 'source' => Resolution::GROUP, 'surcharge' => false], $resolution->settle(329));
    }

    public function test_deepest_group_value_wins_and_zero_stops_inheritance(): void
    {
        $rules = new CustomerPriceRules(self::CATEGORIES, ['beregening' => -1500, 'sproeiers' => 0]);

        $resolution = $rules->resolve('x', 'popup', false, null);
        $this->assertSame('sproeiers', $resolution->categoryId);
        $this->assertSame(1000, $resolution->settle(1000)['price_cents']);
    }

    public function test_net_price_agreement_on_article_beats_everything(): void
    {
        $rules = $this->installerM(
            ['beregening' => self::agreement(Adjustment::percent(-2200), 'cat')],
            ['wc5915' => self::agreement(Adjustment::net(1250), 'art')],
        );

        $resolution = $rules->resolve('wc5915', 'popup', true, 1400);
        $this->assertSame(Resolution::CUSTOMER_ARTICLE, $resolution->source);
        $this->assertSame('art', $resolution->agreementId);
        $this->assertSame(1250, $resolution->settle(1697)['price_cents']);
        // A packaging of 10 pieces: net price per base unit times the factor.
        $this->assertSame(12500, $resolution->settle(16970, null, 0, 10)['price_cents']);
    }

    public function test_customer_category_beats_business_price_and_group(): void
    {
        $rules = $this->installerM(['leidingen' => self::agreement(Adjustment::percent(-2200), 'cat')]);

        $resolution = $rules->resolve('pipe', 'leidingen', false, 900);
        $this->assertSame(Resolution::CUSTOMER_CATEGORY, $resolution->source);
        $this->assertSame(780, $resolution->settle(1000)['price_cents']);
        // Without a customer rule the own business price is an article exception before the group.
        $this->assertSame(Resolution::BUSINESS_PRICE, $rules->resolve('other', 'overig', false, 900)->source);
        $this->assertSame(900, $rules->resolve('other', 'overig', false, 900)->settle(1000)['price_cents']);
    }

    public function test_no_rule_is_the_normal_price(): void
    {
        $this->assertSame(Resolution::NORMAL, CustomerPriceRules::none()->resolve('x', 'popup', false, null)->source);
        $this->assertSame(Resolution::NORMAL, $this->installerM()->resolve('x', null, false, null)->source);
        $this->assertSame(1000, Resolution::normal()->settle(1000)['price_cents']);
    }

    public function test_no_customer_discount_blocks_percentage_discounts_only(): void
    {
        // Group discount skipped: normal price.
        $this->assertSame(Resolution::NORMAL, $this->installerM()->resolve('net', 'popup', true, null)->source);

        // Customer category discount skipped; the group surcharge applies.
        $service = new CustomerPriceRules(self::CATEGORIES, ['beregening' => 1000], ['beregening' => self::agreement(Adjustment::percent(-1000))]);
        $this->assertSame(Resolution::GROUP, $service->resolve('net', 'popup', true, null)->source);
        $this->assertSame(1100, $service->resolve('net', 'popup', true, null)->settle(1000)['price_cents']);

        // An article agreement always applies, also a discount.
        $article = $this->installerM([], ['net' => self::agreement(Adjustment::percent(-3000))]);
        $this->assertSame(700, $article->resolve('net', 'popup', true, null)->settle(1000)['price_cents']);
    }

    public function test_surcharge_is_not_lowered_by_promo_or_tier(): void
    {
        $service = new CustomerPriceRules(self::CATEGORIES, ['beregening' => 1000]);
        $resolution = $service->resolve('wc5919', 'popup', false, null);

        // WC-5919 gross 3,29 +10% = 3,62, also while a private promo of 2,50 and a 20% tier are active.
        $this->assertSame(['price_cents' => 362, 'source' => Resolution::GROUP, 'surcharge' => true], $resolution->settle(329, 250, 2000));
    }

    public function test_discount_never_above_promo_and_lowest_of_tier(): void
    {
        $resolution = $this->installerM()->resolve('x', 'beregening', false, null);

        // -15% = 850; promo 800 is lower.
        $this->assertSame(['price_cents' => 800, 'source' => Resolution::PROMO, 'surcharge' => false], $resolution->settle(1000, 800));
        // Tier 20% = 800 is lower than 850; tier 10% (900) is not.
        $this->assertSame(Resolution::TIER, $resolution->settle(1000, null, 2000)['source']);
        $this->assertSame(850, $resolution->settle(1000, null, 1000)['price_cents']);
    }

    public function test_net_price_above_gross_behaves_as_a_surcharge(): void
    {
        $rules = $this->installerM([], ['x' => self::agreement(Adjustment::net(1200))]);

        $this->assertSame(['price_cents' => 1200, 'source' => Resolution::CUSTOMER_ARTICLE, 'surcharge' => true], $rules->resolve('x', null, false, null)->settle(1000, 500, 5000));
    }

    public function test_adjustment_never_below_one_cent(): void
    {
        $this->assertSame(1, Adjustment::percent(-9000)->on(1));
        $this->assertTrue(Adjustment::percent(-1)->isPercentDiscount());
        $this->assertFalse(Adjustment::percent(0)->isPercentDiscount());
        $this->assertFalse(Adjustment::net(1)->isPercentDiscount());
    }
}
