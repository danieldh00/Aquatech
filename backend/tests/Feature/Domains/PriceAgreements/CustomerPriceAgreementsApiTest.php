<?php

namespace Tests\Feature\Domains\PriceAgreements;

use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroupRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

/**
 * The Prijsafspraken block on the customer card (ADR 0150): price group, custom agreements and the check table.
 */
final class CustomerPriceAgreementsApiTest extends TestCase
{
    use RecordsApiContract, RefreshDatabase, WebshopTestHelpers;

    private function group(string $name): PriceGroup
    {
        $found = PriceGroup::query()->where('name', $name)->first();
        $this->assertInstanceOf(PriceGroup::class, $found);

        return $found;
    }

    private function rule(PriceGroup $group, string $categoryId, int $bp): void
    {
        $rule = new PriceGroupRule;
        $rule->forceFill(['price_group_id' => $group->id, 'category_id' => $categoryId, 'adjustment_bp' => $bp])->save();
    }

    public function test_needs_login_right_and_known_customer(): void
    {
        $customer = $this->customer('zakelijk');
        $url = "/api/customers/{$customer->id}/price-agreements";
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, ['price_group_id' => null, 'agreements' => []])->assertForbidden();
        $this->postJson("/api/customers/{$customer->id}/price-check", ['codes' => ['X']])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/customers/'.Str::uuid().'/price-agreements')->assertNotFound();
    }

    public function test_a_wholesale_group_sets_the_wholesale_mark_and_a_hand_set_mark_survives_an_unchanged_group(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = $this->customer('zakelijk');
        $url = "/api/customers/{$customer->id}/price-agreements";

        $this->putJson($url, ['price_group_id' => $this->group('Groothandel')->id, 'agreements' => []])->assertOk();
        $this->assertTrue($customer->refresh()->wholesale);
        $this->putJson($url, ['price_group_id' => $this->group('Installateur M')->id, 'agreements' => []])->assertOk();
        $this->assertFalse($customer->refresh()->wholesale);

        $customer->forceFill(['wholesale' => true])->save();
        $this->putJson($url, ['price_group_id' => $this->group('Installateur M')->id, 'agreements' => []])->assertOk();
        $this->assertTrue($customer->refresh()->wholesale);
    }

    public function test_group_and_agreements_give_the_customer_price_with_source(): void
    {
        $beregening = $this->category('Beregening');
        $sproeiers = $this->category('Pop-up sproeiers', $beregening);
        $leidingen = $this->category('Leidingen en toebehoren');
        $medium = $this->group('Installateur M');
        $this->rule($medium, $beregening->id, -1500);
        $this->rule($medium, $leidingen->id, -1800);
        $this->shopArticle('WC-5915', 1697, ['category_id' => $sproeiers->id, 'cost_price_cents' => 860]);
        $this->shopArticle('WC-5919', 329, ['category_id' => $sproeiers->id, 'cost_price_cents' => 300]);
        $this->shopArticle('PE-25', 1000, ['category_id' => $leidingen->id]);
        $customer = $this->customer('zakelijk');
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson("/api/customers/{$customer->id}/price-agreements", [
            'price_group_id' => $medium->id,
            'agreements' => [
                ['category_id' => $leidingen->id, 'kind' => 'korting', 'value_bp' => 2200, 'note' => 'Afspraak jaarvolume'],
                ['article_code' => 'wc-5915', 'kind' => 'netto', 'net_price_cents' => 1250, 'project' => 'Project Ede', 'valid_until' => '2099-03-31'],
            ],
        ])->assertOk()
            ->assertJsonPath('price_group_id', $medium->id)
            ->assertJsonPath('agreements.0.group_bp', -1800)
            ->assertJsonPath('agreements.1.article_code', 'WC-5915')
            ->assertJsonPath('agreements.1.group_price_cents', 1442)
            ->assertJsonPath('agreements.1.expired', false);
        $this->assertSame($medium->id, DB::table('customers')->where('id', $customer->id)->value('price_group_id'));

        /** @var list<array{price_cents: int, source_label: string, margin_bp: int|null, below_cost: bool}> $lines */
        $lines = $this->postJson("/api/customers/{$customer->id}/price-check", ['codes' => ['WC-5915', 'wc-5919', 'PE-25', 'NOPE']])
            ->assertOk()->assertJsonPath('missing', ['NOPE'])->json('lines');
        $this->assertSame([1250, 280, 780], array_column($lines, 'price_cents'));
        $this->assertSame(['Maatwerk artikel', 'Prijsgroep (Beregening −15%)', 'Maatwerk categorie (Leidingen en toebehoren −22%)'], array_column($lines, 'source_label'));
        $this->assertSame(3120, $lines[0]['margin_bp']);
        $this->assertTrue($lines[1]['below_cost']);
    }

    public function test_surcharge_group_shows_surcharge_to_staff(): void
    {
        $overig = $this->category('Overig');
        $this->shopArticle('WC-5919', 329, ['category_id' => $overig->id]);
        $service = new PriceGroup;
        $service->forceFill(['name' => 'Installatieservice', 'sort' => 9])->save();
        $this->rule($service, $overig->id, 1000);
        $customer = $this->customer('zakelijk', ['price_group_id' => $service->id]);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson("/api/customers/{$customer->id}/price-check", ['codes' => ['WC-5919']])->assertOk()
            ->assertJsonPath('lines.0.price_cents', 362)
            ->assertJsonPath('lines.0.surcharge', true)
            ->assertJsonPath('lines.0.source_label', 'Prijsgroep (Overig +10%)');
    }

    public function test_validation(): void
    {
        $category = $this->category('Overig');
        $customer = $this->customer('zakelijk');
        $private = $this->customer();
        $this->actingAs(User::factory()->admin()->create());
        $url = "/api/customers/{$customer->id}/price-agreements";
        $line = fn (array $fields): array => ['price_group_id' => null, 'agreements' => [['category_id' => $category->id, 'kind' => 'korting', 'value_bp' => 500, ...$fields]]];

        $this->putJson("/api/customers/{$private->id}/price-agreements", ['price_group_id' => null, 'agreements' => []])->assertJsonValidationErrors('price_group_id');
        $this->putJson($url, ['price_group_id' => (string) Str::uuid(), 'agreements' => []])->assertJsonValidationErrors('price_group_id');
        $this->putJson($url, $line(['category_id' => null]))->assertJsonValidationErrors('agreements.0.category_id');
        $this->putJson($url, $line(['article_code' => 'X1']))->assertJsonValidationErrors('agreements.0.category_id');
        $this->putJson($url, $line(['category_id' => (string) Str::uuid()]))->assertJsonValidationErrors('agreements.0.category_id');
        $this->putJson($url, $line(['category_id' => null, 'article_code' => 'NOPE']))->assertJsonValidationErrors('agreements.0.article_code');
        $this->putJson($url, $line(['kind' => 'netto', 'net_price_cents' => 100]))->assertJsonValidationErrors('agreements.0.kind');
        $this->putJson($url, $line(['value_bp' => 9500]))->assertJsonValidationErrors('agreements.0.value_bp');
        $this->putJson($url, $line(['kind' => 'opslag', 'value_bp' => 9500]))->assertOk();
        $this->putJson($url, $line(['valid_until' => '31-03-2027']))->assertJsonValidationErrors('agreements.0.valid_until');
        $this->postJson("/api/customers/{$customer->id}/price-check", ['codes' => []])->assertUnprocessable();
    }

    public function test_contract_without_the_right_on_project_amounts(): void
    {
        $this->shopArticle('WC-5915', 1697, ['cost_price_cents' => 860]);
        $customer = $this->customer('zakelijk');
        $url = "/api/customers/{$customer->id}";
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson($url.'/price-agreements', ['price_group_id' => null, 'agreements' => [['article_code' => 'WC-5915', 'kind' => 'netto', 'net_price_cents' => 1250]]])->assertOk();
        $this->assertContract('customer-price-agreements-admin', $this->getJson($url.'/price-agreements'));

        $this->actingAs(User::factory()->withRights('instellingen.volledig', 'klanten.volledig')->withTwoFactor()->create());
        $this->assertContract('customer-price-agreements-no-amounts', $this->getJson($url.'/price-agreements')->assertJsonMissingPath('agreements.0.net_price_cents'));
        $this->assertContract('customer-price-check-no-amounts', $this->postJson($url.'/price-check', ['codes' => ['WC-5915']])->assertJsonMissingPath('lines.0.price_cents'));
    }

    public function test_the_price_check_counts_the_inbound_transport_as_cost(): void
    {
        // Melding: TAK-0525 (D-031).
        $this->shopArticle('TANK-1', 2000, ['category_id' => $this->category('Tanks')->id, 'cost_price_cents' => 1000, 'transport_cost_cents' => 300]);
        $customer = $this->customer('zakelijk');
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson("/api/customers/{$customer->id}/price-agreements", ['price_group_id' => null, 'agreements' => [['article_code' => 'TANK-1', 'kind' => 'netto', 'net_price_cents' => 1200]]])->assertOk();

        $this->postJson("/api/customers/{$customer->id}/price-check", ['codes' => ['TANK-1']])->assertOk()
            ->assertJsonPath('lines.0.price_cents', 1200)->assertJsonPath('lines.0.cost_cents', 1300)
            ->assertJsonPath('lines.0.margin_bp', -833)->assertJsonPath('lines.0.below_cost', true);
    }

    public function test_an_article_with_small_letters_in_its_code_can_have_an_agreement(): void
    {
        // Melding: TAK-0525 (D-107).
        $this->shopArticle('Slang-16', 1000, ['category_id' => $this->category('Slangen')->id]);
        $customer = $this->customer('zakelijk');
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson("/api/customers/{$customer->id}/price-agreements", ['price_group_id' => null, 'agreements' => [['article_code' => 'Slang-16', 'kind' => 'netto', 'net_price_cents' => 900]]])
            ->assertOk()->assertJsonPath('agreements.0.article_code', 'Slang-16');
        $this->postJson("/api/customers/{$customer->id}/price-check", ['codes' => ['slang-16']])->assertOk()->assertJsonPath('missing', [])->assertJsonPath('lines.0.price_cents', 900);
    }
}
