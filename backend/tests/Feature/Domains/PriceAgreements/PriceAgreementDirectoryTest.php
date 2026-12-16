<?php

namespace Tests\Feature\Domains\PriceAgreements;

use App\Domains\PriceAgreements\CustomerPriceAgreement;
use App\Domains\PriceAgreements\PriceAgreementDirectory;
use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroupRule;
use App\Domains\PriceAgreements\Resolution;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Loading the Prijsafspraken of a customer from the database (ADR 0150) and the database guards on agreements.
 */
final class PriceAgreementDirectoryTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    /**
     * @param  array<string, mixed>  $fields
     */
    private function agreement(string $customerId, array $fields): CustomerPriceAgreement
    {
        $agreement = new CustomerPriceAgreement;
        $agreement->forceFill(['customer_id' => $customerId, ...$fields])->save();

        return $agreement;
    }

    public function test_loads_group_rules_and_only_valid_agreements(): void
    {
        $beregening = $this->category('Beregening');
        $sproeiers = $this->category('Sproeiers', $beregening);
        $leidingen = $this->category('Leidingen');
        $group = new PriceGroup;
        $group->forceFill(['name' => 'Installateur M'])->save();
        $rule = new PriceGroupRule;
        $rule->forceFill(['price_group_id' => $group->id, 'category_id' => $beregening->id, 'adjustment_bp' => -1500])->save();
        $customer = $this->customer('zakelijk', ['price_group_id' => $group->id]);
        $article = $this->shopArticle('WC-5915', 1697, ['category_id' => $sproeiers->id]);
        $other = $this->shopArticle('WC-5919', 329, ['category_id' => $sproeiers->id]);
        $this->agreement($customer->id, ['article_id' => $article->id, 'kind' => 'netto', 'net_price_cents' => 1250, 'project' => 'Project Ede', 'valid_until' => '2027-03-31']);
        $this->agreement($customer->id, ['category_id' => $leidingen->id, 'kind' => 'korting', 'value_bp' => 2200, 'valid_until' => '2026-12-15']);

        $rules = app(PriceAgreementDirectory::class)->rulesFor($customer->id, $group->id, '2026-12-16');

        $this->assertSame(1250, $rules->resolve($article->id, $sproeiers->id, false, null)->settle(1697)['price_cents']);
        $this->assertSame(280, $rules->resolve($other->id, $sproeiers->id, false, null)->settle(329)['price_cents']);
        // The Leidingen agreement expired yesterday: no rule there.
        $this->assertSame(Resolution::NORMAL, $rules->resolve('x', $leidingen->id, false, null)->source);
        // After 31-03-2027 the net price stops; the group applies again.
        $later = app(PriceAgreementDirectory::class)->rulesFor($customer->id, $group->id, '2027-04-01');
        $this->assertSame(Resolution::GROUP, $later->resolve($article->id, $sproeiers->id, false, null)->source);
    }

    public function test_customer_without_group_or_agreements_gets_no_rules(): void
    {
        $rules = app(PriceAgreementDirectory::class)->rulesFor(null, null, '2026-12-16');

        $this->assertSame(Resolution::NORMAL, $rules->resolve('x', null, false, null)->source);
    }

    public function test_database_refuses_a_net_price_on_a_category(): void
    {
        $customer = $this->customer('zakelijk');
        $category = $this->category('Overig');

        $this->expectException(QueryException::class);
        $this->agreement($customer->id, ['category_id' => $category->id, 'kind' => 'netto', 'net_price_cents' => 100]);
    }

    public function test_database_refuses_an_agreement_on_both_category_and_article(): void
    {
        $customer = $this->customer('zakelijk');
        $category = $this->category('Overig');
        $article = $this->shopArticle('A1', 100);

        $this->expectException(QueryException::class);
        $this->agreement($customer->id, ['category_id' => $category->id, 'article_id' => $article->id, 'kind' => 'korting', 'value_bp' => 500]);
    }

    public function test_deleting_a_group_clears_the_customer_group(): void
    {
        $group = new PriceGroup;
        $group->forceFill(['name' => 'Groothandel'])->save();
        $customer = $this->customer('zakelijk', ['price_group_id' => $group->id]);

        $group->delete();

        $this->assertNull(DB::table('customers')->where('id', $customer->id)->value('price_group_id'));
    }
}
