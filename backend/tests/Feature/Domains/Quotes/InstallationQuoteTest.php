<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\CustomerPriceAgreement;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * The Installatie quote (ADR 0172): the kind of a quote, posts, hours, travel and crew. The amounts are the examples of
 * Melding: TAK-0360, TAK-0361, TAK-0362, TAK-0364 and TAK-0365.
 */
final class InstallationQuoteTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;
    use StockTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
    }

    public function test_a_post_adds_up_its_parts_and_a_typed_amount_wins(): void
    {
        $this->beheer();
        $pipe = $this->article('PE.25');
        // 40 x 18,50 + 6,0 h x 55,00 = 1.070,00.
        $post = ['kind' => 'materiaal_werk', 'expected_minutes_hundredths' => 36000, 'parts' => [
            ['kind' => 'artikel', 'article_id' => $pipe->id, 'code' => 'PE.25', 'description' => 'Leiding', 'quantity' => '40', 'unit' => 'm', 'unit_price_cents' => 1850, 'note' => 'langs de haag'],
        ]];
        $this->postJson('/api/quotes/preview', $this->draft([$this->postLine('Leidingwerk', $post)]))->assertOk()
            ->assertJsonPath('excl_cents', 107000)->assertJsonPath('lines.0.calc.material_cents', 74000)->assertJsonPath('lines.0.calc.labour_cents', 33000)
            ->assertJsonPath('sections.0.section', 'post');
        $quote = $this->postJson('/api/quotes', $this->draft([$this->postLine('Leidingwerk', [...$post, 'amount_cents' => 110000])]))->assertCreated()
            ->assertJsonPath('excl_cents', 110000)->assertJsonPath('lines.0.calc.calculated_cents', 107000)
            ->assertJsonPath('lines.0.post.parts.0.note', 'langs de haag')->assertJsonPath('lines.0.unit', null);

        // Work only, 40 m: 8,0 h x 55,00 + 150,00 = 590,00, and never an article in it.
        $this->postJson('/api/quotes/preview', $this->draft([$this->postLine('Sleuven maken', ['kind' => 'werk', 'quantity' => '40', 'unit' => 'm', 'expected_minutes_hundredths' => 48000, 'parts' => [
            ['kind' => 'kosten', 'description' => 'Sleuvenfrees', 'quantity' => '1', 'unit_price_cents' => 15000],
            ['kind' => 'artikel', 'article_id' => $pipe->id, 'description' => 'Leiding', 'quantity' => '1', 'unit_price_cents' => 1850],
        ]])]))->assertOk()->assertJsonPath('excl_cents', 59000)->assertJsonCount(1, 'lines.0.post.parts');

        // The customer sees the name and the amount, nothing of what is behind it.
        $url = $this->postJson('/api/quotes/'.$this->id($quote).'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);
        $this->app['auth']->forgetGuards();
        $public = (string) $this->getJson('/api/public/quote', ['X-Offerte-Token' => substr($url, (int) strpos($url, '#t=') + 3)])->assertOk()->getContent();
        $this->assertStringContainsString('Leidingwerk', $public);
        foreach (['langs de haag', '"parts"', '"calc"', '"installation"', 'minutes', 'PE.25'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $public);
        }
    }

    public function test_a_post_line_without_content_or_price_is_calculated_from_what_is_added_later(): void
    {
        $this->beheer();
        $line = ['description' => 'Uit een sjabloon', 'quantity' => '1', 'vat_rate' => 21, 'section' => 'post'];
        $this->postJson('/api/quotes', $this->draft([[...$line, 'unit_price_cents' => 0], [...$line, 'unit_price_cents' => 5000]], []))->assertCreated()
            ->assertJsonPath('lines.0.post.amount_cents', null)->assertJsonPath('lines.1.post.amount_cents', 5000)->assertJsonPath('excl_cents', 5000);
    }

    public function test_hours_follow_the_installation_times_and_a_typed_time_becomes_the_default_once(): void
    {
        $this->beheer();
        $category = new Category;
        $category->forceFill(['name' => 'Sproeiers', 'level' => 1, 'sort' => 1, 'install_minutes_hundredths' => 900])->save();
        $inherits = $this->article('SPR.1', 100, ['category_id' => $category->id]);
        $own = $this->article('NOZ.1', 100, ['category_id' => $category->id, 'install_minutes_hundredths' => 600]);
        $none = $this->article('KNIE.1');
        $lines = [$this->material($inherits, '40', 'a'), $this->material($own, '40', 'b'), $this->material($none, '3', 'c')];

        // 40 x 9 min + 40 x 6 min = 10,0 hours on the labour post that links the lines; one article has no time.
        $labour = ['key' => 'werk', 'description' => 'Montage', 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'arbeid', 'post' => ['kind' => 'werk', 'links' => ['a', 'b', 'c']]];
        $this->postJson('/api/quotes/preview', $this->draft([...$lines, $labour]))->assertOk()
            ->assertJsonPath('installation.result.normal_minutes_hundredths', 60000)->assertJsonPath('installation.result.missing', 1)
            ->assertJsonPath('lines.3.calc.labour_cents', 55000);

        $url = '/api/quotes/article-times/'.$none->id;
        $this->putJson($url, ['minutes_hundredths' => 900])->assertOk()->assertExactJson(['saved' => true]);
        // It has a time now: another one stays on the quote, unless it is saved as the default on purpose.
        $this->putJson($url, ['minutes_hundredths' => 1200])->assertOk()->assertExactJson(['saved' => false]);
        $this->assertSame(900, $none->refresh()->install_minutes_hundredths);
        $this->putJson($url, ['minutes_hundredths' => 1200, 'replace' => true])->assertOk()->assertExactJson(['saved' => true]);
        $this->assertSame(1200, $none->refresh()->install_minutes_hundredths);
        $this->putJson($url, ['minutes_hundredths' => -1])->assertUnprocessable();
        $this->putJson('/api/quotes/article-times/'.Str::uuid()->toString(), ['minutes_hundredths' => 1])->assertNotFound();
        $this->actingAs(User::factory()->withRights('offertes.volledig')->create())->putJson($url, ['minutes_hundredths' => 1])->assertForbidden();
    }

    public function test_the_correction_on_labour_leaves_typed_amounts_alone(): void
    {
        $this->beheer();
        $draft = $this->draft([
            $this->postLine('A', ['kind' => 'werk', 'expected_minutes_hundredths' => 60000]),
            $this->postLine('B', ['kind' => 'werk', 'expected_minutes_hundredths' => 60000, 'amount_cents' => 40000]),
        ], ['correction_bp' => 1000]);
        $this->postJson('/api/quotes/preview', $draft)->assertOk()
            ->assertJsonPath('lines.0.amount_cents', 60500)->assertJsonPath('lines.0.calc.correction_cents', 5500)->assertJsonPath('lines.1.amount_cents', 40000);
    }

    public function test_travel_raises_the_total_by_exactly_its_amount(): void
    {
        $this->beheer();
        $this->settings(['km_rate_cents' => 50]);
        // 48 h alone = 6 days; 6 x (90 km x 0,50 + 2,1 h x 55,00) = 6 x (45,00 + 115,50) = 963,00.
        $lines = [
            $this->postLine('Werk', ['kind' => 'werk', 'expected_minutes_hundredths' => 288000, 'amount_cents' => 333333]),
            $this->postLine('Rest', ['kind' => 'werk', 'amount_cents' => 632667]),
        ];
        $travel = ['km_hundredths' => 9000, 'minutes_hundredths' => 12600];
        $plain = $this->postJson('/api/quotes/preview', $this->draft($lines, ['travel' => ['mode' => 'niet', ...$travel]]))->assertOk()->assertJsonPath('excl_cents', 966000);
        $this->assertSame(0, $plain->json('installation.result.travel.amount_cents'));
        $spread = $this->postJson('/api/quotes/preview', $this->draft($lines, ['travel' => ['mode' => 'verdelen', ...$travel]]))->assertOk()
            ->assertJsonPath('installation.result.travel.days', 6)->assertJsonPath('installation.result.travel.amount_cents', 96300)
            ->assertJsonPath('excl_cents', 966000 + 96300)->assertJsonCount(2, 'lines');
        $this->assertSame(333333, $spread->json('lines.0.base_unit_price_cents'));

        // As a separate line: the same total, and the line is not a line of the editor.
        $id = $this->id($this->postJson('/api/quotes', $this->draft($lines, ['travel' => ['mode' => 'regel', ...$travel]]))->assertCreated()->assertJsonPath('excl_cents', 966000 + 96300));
        $this->assertSame(1, DB::table('quote_lines')->where('quote_id', $id)->where('line_key', 'reiskosten')->count());
        // Saved again and copied: never a second travel line.
        $copy = $this->postJson('/api/quotes/'.$id.'/copy')->assertCreated()->assertJsonPath('excl_cents', 966000 + 96300);
        $this->assertSame(1, DB::table('quote_lines')->where('quote_id', $this->id($copy))->where('line_key', 'reiskosten')->count());
    }

    public function test_the_crew_changes_cost_and_days_but_never_the_price(): void
    {
        $admin = $this->beheer();
        $this->settings(['km_rate_cents' => 30, 'hourly_cost_cents' => 3500]);
        $draft = fn (?array $crew): array => $this->draft([$this->postLine('Werk', ['kind' => 'werk', 'expected_minutes_hundredths' => 288000])],
            ['travel' => ['mode' => 'verdelen', 'km_hundredths' => 10000, 'minutes_hundredths' => 12000], ...($crew === null ? [] : ['own_crew' => $crew])]);
        $alone = $this->postJson('/api/quotes/preview', $draft(null))->assertOk()->assertJsonPath('installation.result.own_crew_result.days', 6);
        $helper = ['helpers' => [['name' => 'Hulp', 'cost_rate_cents' => 2000, 'tempo_pct' => 50, 'days' => 2]], 'companies' => []];
        $this->postJson('/api/quotes/preview', $draft($helper))->assertOk()->assertJsonPath('installation.result.own_crew_result.days', 5)
            ->assertJsonPath('excl_cents', $alone->json('excl_cents'))
            ->assertJsonPath('installation.result.own_crew_result.price_cents', $alone->json('installation.result.own_crew_result.price_cents'));

        // Only the Beheerder sees or changes the crew; saving by someone else leaves it as it is.
        $id = $this->id($this->postJson('/api/quotes', $draft($helper))->assertCreated());
        $seller = User::factory()->withRights('offertes.volledig', 'offertes.alle', 'gegevens.projectbedragen')->create();
        $this->actingAs($seller);
        $seen = (string) $this->getJson('/api/quotes/'.$id)->assertOk()->getContent();
        foreach (['own_crew', 'crew_prices', 'cost_rate_cents', 'Hulp'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $seen);
        }
        $this->putJson('/api/quotes/'.$id, $draft(['helpers' => [], 'companies' => []]))->assertOk();
        $this->putJson('/api/quotes/'.$id, $draft(null))->assertOk();
        // Also when the kind goes to Handel and back.
        $this->putJson('/api/quotes/'.$id, ['kind' => 'handel', 'lines' => []])->assertOk()->assertJsonPath('installation', null);
        $this->putJson('/api/quotes/'.$id, $draft(null))->assertOk();
        $this->actingAs($admin)->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('installation.own_crew.helpers.0.name', 'Hulp');
    }

    public function test_the_kind_follows_the_customer_and_trade_has_article_lines_only(): void
    {
        $this->beheer();
        $customer = new Customer;
        $customer->forceFill(['name' => 'Hovenier', 'company_name' => 'Hovenier', 'customer_group' => Customer::BUSINESS, 'quote_kind' => 'installatie'])->save();
        $article = $this->article('KBI.1', 100, ['sale_price_cents' => 1000]);
        $this->postJson('/api/quotes', ['customer_id' => $customer->id, 'lines' => []])->assertCreated()->assertJsonPath('kind', 'installatie');
        $trade = $this->postJson('/api/quotes', ['lines' => [$this->material($article, '2', 'a')]])->assertCreated()
            ->assertJsonPath('kind', 'handel')->assertJsonPath('installation', null)->assertJsonPath('intro', QuoteSettings::DEFAULT_TRADE_INTRO);
        $this->putJson('/api/quotes/'.$this->id($trade), ['kind' => 'handel', 'lines' => [$this->postLine('Werk', ['kind' => 'werk'])]])->assertUnprocessable()->assertJsonPath('code', 'trade_articles_only');
        $this->putJson('/api/quotes/'.$this->id($trade), ['kind' => 'iets', 'lines' => []])->assertUnprocessable();
        $this->getJson('/api/quotes?kind=handel')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/quotes?kind=iets')->assertUnprocessable();

        // The surcharge of Prijsafspraken counts on an Installatie quote only.
        (new CustomerPriceAgreement)->forceFill(['customer_id' => $customer->id, 'article_id' => $article->id, 'kind' => 'opslag', 'value_bp' => 1000])->save();
        $facts = fn (string $kind): TestResponse => $this->postJson('/api/quotes/article-facts', ['article_ids' => [$article->id], 'customer_id' => $customer->id, 'kind' => $kind])->assertOk();
        $facts('installatie')->assertJsonPath('data.0.unit_price_cents', 1100);
        $facts('handel')->assertJsonPath('data.0.unit_price_cents', 1000);
        $this->getJson('/api/quotes/articles?q=KBI&kind=handel&customer_id='.$customer->id)->assertOk()->assertJsonPath('data.0.unit_price_cents', 1000);
    }

    public function test_templates_have_five_defaults_and_make_a_post_for_a_number_of_units(): void
    {
        $this->getJson('/api/quotes/installation-templates')->assertUnauthorized();
        $this->putJson('/api/quotes/installation-templates', [])->assertUnauthorized();
        $this->deleteJson('/api/quotes/installation-templates/sleuven-maken')->assertUnauthorized();
        $this->postJson('/api/quotes/installation-templates/sleuven-maken/post')->assertUnauthorized();
        $this->beheer();
        $this->getJson('/api/quotes/installation-templates')->assertOk()->assertJsonCount(5, 'templates')
            ->assertJsonPath('templates.0.name', 'Sleuven maken')->assertJsonPath('templates.0.unit_minutes_hundredths', null)->assertJsonPath('templates.2.parts.0.kind', 'kosten');
        $article = $this->article('SPR.9', 100, ['sale_price_cents' => 1250]);
        $saved = $this->putJson('/api/quotes/installation-templates', ['template' => [
            'name' => 'Zone aanleggen', 'kind' => 'materiaal_werk', 'unit' => 'zone', 'unit_minutes_hundredths' => 12000,
            'parts' => [['kind' => 'artikel', 'article_id' => $article->id, 'code' => 'SPR.9', 'description' => 'Sproeier', 'quantity' => '6', 'unit' => 'st', 'unit_price_cents' => 99]],
        ]])->assertOk()->assertJsonCount(6, 'templates')->assertJsonPath('templates.5.parts.0.unit_price_cents', 0)->json('templates.5.id');
        $this->assertIsString($saved);
        $this->postJson('/api/quotes/installation-templates/'.$saved.'/post', ['quantity' => '3'])->assertOk()
            ->assertJsonPath('name', 'Zone aanleggen')->assertJsonPath('post.quantity', '3')->assertJsonPath('post.parts.0.quantity', '18')->assertJsonPath('post.parts.0.unit_price_cents', 1250);
        $this->postJson('/api/quotes/installation-templates/'.$saved.'/post', ['quantity' => 'drie'])->assertUnprocessable();
        $this->postJson('/api/quotes/installation-templates/bestaat-niet/post', ['quantity' => '3'])->assertNotFound();
        $this->putJson('/api/quotes/installation-templates', ['template' => ['name' => 'sleuven maken', 'kind' => 'werk', 'unit' => 'm']])->assertUnprocessable();
        $this->deleteJson('/api/quotes/installation-templates/'.$saved)->assertOk()->assertJsonCount(5, 'templates');
        $this->deleteJson('/api/quotes/installation-templates/'.$saved)->assertNotFound();

        $this->actingAs(User::factory()->withRights('offertes.volledig')->create());
        $this->getJson('/api/quotes/installation-templates')->assertOk();
        $this->putJson('/api/quotes/installation-templates', ['template' => ['name' => 'X', 'kind' => 'werk', 'unit' => 'm']])->assertForbidden();
        $this->deleteJson('/api/quotes/installation-templates/sleuven-maken')->assertForbidden();
    }

    public function test_the_article_routes_need_sign_in_a_right_and_valid_input(): void
    {
        $time = '/api/quotes/article-times/'.Str::uuid()->toString();
        $this->postJson('/api/quotes/article-facts')->assertUnauthorized();
        $this->putJson($time)->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('klanten')->create());
        $this->postJson('/api/quotes/article-facts')->assertForbidden();
        $this->putJson($time, ['minutes_hundredths' => 1])->assertForbidden();
        $this->beheer();
        $this->postJson('/api/quotes/article-facts', ['article_ids' => 'x'])->assertUnprocessable();
    }

    public function test_extreme_input_is_refused_and_never_an_error(): void
    {
        $this->beheer();
        $part = ['kind' => 'artikel', 'description' => 'Buis', 'quantity' => '1000000', 'unit_price_cents' => 100, 'minutes_hundredths' => 60000000];
        $post = fn (array $parts): array => $this->draft([$this->postLine('Werk', ['kind' => 'materiaal_werk', 'parts' => $parts])], []);
        $this->postJson('/api/quotes/preview', $post([$part]))->assertUnprocessable()->assertJsonPath('code', 'too_large');
        $this->postJson('/api/quotes/preview', $this->draft([], ['unplaced' => [$part]]))->assertUnprocessable()->assertJsonPath('code', 'too_large');
        $line = $this->postLine('Werk', ['kind' => 'materiaal_werk', 'parts' => array_fill(0, 200, ['kind' => 'artikel', 'description' => 'Buis', 'quantity' => '1'])]);
        $this->postJson('/api/quotes/preview', $this->draft(array_fill(0, 11, $line), []))->assertUnprocessable()->assertJsonValidationErrorFor('lines');
    }

    public function test_the_margin_of_a_post_counts_articles_hours_costs_and_travel(): void
    {
        $this->beheer();
        $this->settings(['km_rate_cents' => 50, 'hourly_cost_cents' => 4000]);
        $this->article('PE.25', 1000);
        $draft = $this->draft([$this->postLine('Leidingwerk', ['kind' => 'materiaal_werk', 'expected_minutes_hundredths' => 36000, 'parts' => [
            ['kind' => 'artikel', 'code' => 'PE.25', 'description' => 'Leiding', 'quantity' => '40', 'unit_price_cents' => 1850],
            ['kind' => 'kosten', 'description' => 'Frees', 'quantity' => '1', 'unit_price_cents' => 5000],
        ]])], ['travel' => ['mode' => 'niet', 'km_hundredths' => 10000, 'minutes_hundredths' => 6000]]);
        // Post 400,00 + 240,00 + 50,00; travel 1 day: 50,00 + 1 h x 40,00.
        $this->postJson('/api/quotes/margin', $draft)->assertOk()->assertJsonPath('lines.0.margin.cost_cents', 69000)
            ->assertJsonPath('travel_cost_cents', 9000)->assertJsonPath('cost_cents', 78000)->assertJsonPath('margin_cents', 112000 - 78000);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function settings(array $settings): void
    {
        app(Settings::class)->set('quoting', QuoteSettings::clean($settings));
        $this->app->forgetInstance(Settings::class);
    }

    private function beheer(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        return $admin;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $installation
     * @return array{kind: string, customer: array<string, string>, installation: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    private function draft(array $lines, array $installation = []): array
    {
        return ['kind' => 'installatie', 'customer' => ['name' => 'Jan Tuin'], 'installation' => $installation, 'lines' => $lines];
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    private function postLine(string $name, array $post): array
    {
        return ['description' => $name, 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'post', 'post' => $post];
    }

    /**
     * @return array<string, mixed>
     */
    private function material(Article $article, string $quantity, string $key): array
    {
        return ['key' => $key, 'article_id' => $article->id, 'code' => $article->code, 'description' => $article->name, 'quantity' => $quantity, 'unit' => 'st', 'unit_price_cents' => 1000, 'vat_rate' => 21, 'section' => 'materiaal'];
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function id(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
