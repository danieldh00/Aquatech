<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleRelated;
use App\Domains\Articles\Category;
use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\CustomerPriceAgreement;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\Quotes\QuoteWorkOrderSource;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\FakesPdok;
use Tests\Support\PdfText;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

/**
 * The Installatie quote (ADR 0172): the kind of a quote, posts, hours, travel and crew. The amounts are the examples of
 * Melding: TAK-0360, TAK-0361, TAK-0362, TAK-0364 and TAK-0365.
 */
final class InstallationQuoteTest extends TestCase
{
    use FakesPdok;
    use RecordsApiContract;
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

    public function test_a_loose_material_line_with_a_time_brings_its_labour_once(): void
    {
        $this->beheer();
        $this->settings(['hourly_rate_cents' => 5500, 'hourly_cost_cents' => 4000]);
        $flow = $this->article('PRESS.13A', 5000, ['install_minutes_hundredths' => 2500]);
        $loose = [...$this->material($flow, '1', 'a'), 'unit_price_cents' => 8292];

        // 25 minutes at 55,00 is 22,92, on top of the material, and it counts in the hours.
        $this->postJson('/api/quotes/preview', $this->draft([$loose]))->assertOk()->assertJsonPath('excl_cents', 8292 + 2292)
            ->assertJsonPath('installation.result.loose', ['amount_cents' => 2292, 'minutes_hundredths' => 2500])
            ->assertJsonPath('installation.result.normal_minutes_hundredths', 2500)->assertJsonPath('installation.result.expected_minutes_hundredths', 2500)->assertJsonPath('installation.result.labour_cents', 2292);
        $this->postJson('/api/quotes/preview', $this->draft([$loose], ['correction_bp' => 1000]))->assertOk()->assertJsonPath('excl_cents', 8292 + 2292 + 229);

        // Spread travel costs are in the amount that is shown, as in what the customer reads.
        $spread = $this->postJson('/api/quotes/preview', $this->draft([$loose], ['travel' => ['mode' => 'verdelen', 'km_hundredths' => 5000, 'minutes_hundredths' => 6000]]))->assertOk();
        $shown = $spread->json('installation.result.loose.amount_cents');
        $material = $spread->json('lines.0.amount_cents');
        $this->assertIsInt($shown);
        $this->assertIsInt($material);
        $this->assertGreaterThan(2292, $shown);
        $spread->assertJsonPath('excl_cents', $material + $shown);

        // Never twice: a labour post that links the line, or hours typed for the whole job, take its place.
        $labour = ['description' => 'Montage', 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'arbeid'];
        $this->postJson('/api/quotes/preview', $this->draft([$loose, [...$labour, 'post' => ['kind' => 'werk', 'links' => ['a']]]]))->assertOk()
            ->assertJsonPath('excl_cents', 8292 + 2292)->assertJsonPath('installation.result.loose', null)->assertJsonPath('installation.result.normal_minutes_hundredths', 2500);
        $this->postJson('/api/quotes/preview', $this->draft([$loose, [...$labour, 'unit' => 'uur', 'quantity' => '2', 'unit_price_cents' => 5500]]))->assertOk()
            ->assertJsonPath('excl_cents', 8292 + 11000)->assertJsonPath('installation.result.loose', null);
        // An hour line the customer may decline does not take its place.
        $this->postJson('/api/quotes/preview', $this->draft([$loose, [...$labour, 'unit' => 'uur', 'quantity' => '2', 'unit_price_cents' => 5500, 'optional' => true, 'selected' => false]]))->assertOk()
            ->assertJsonPath('excl_cents', 8292 + 2292);
        $this->postJson('/api/quotes/preview', [...$this->draft([$loose]), 'kind' => 'handel'])->assertOk()->assertJsonPath('excl_cents', 8292);

        // Saved it is an ordinary line, and saving again does not add another.
        $made = $this->postJson('/api/quotes', $this->draft([$loose]))->assertCreated()->assertJsonCount(2, 'lines')->assertJsonPath('lines.1.description', 'Arbeid')->assertJsonPath('lines.1.amount_cents', 2292);
        $id = $this->id($made);
        $sent = $made->json('lines');
        $this->assertIsArray($sent);
        $this->putJson('/api/quotes/'.$id, $this->draft([$loose, ['key' => 'arbeid-materiaal', 'description' => 'Arbeid', 'quantity' => '1', 'unit_price_cents' => 2292, 'vat_rate' => 21, 'section' => 'arbeid', 'post' => ['kind' => 'werk']]]))->assertOk()
            ->assertJsonCount(2, 'lines')->assertJsonPath('excl_cents', 8292 + 2292);
        $this->assertStringNotContainsString('minutes', $this->publicText($id));

        // The hours go to the work order as planned hours.
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $source = app(QuoteWorkOrderSource::class)->forWorkOrder($id);
        $this->assertSame([null, 2500], array_map(static fn (array $line): ?int => $line['post']['expected_minutes'] ?? null, $source['lines'] ?? []));
    }

    public function test_the_customer_never_pays_the_labour_of_an_option_that_is_declined(): void
    {
        $this->beheer();
        $this->settings(['hourly_rate_cents' => 5500]);
        [$fixed, $option] = $this->fixedLineAndOption(true);
        $id = $this->id($this->postJson('/api/quotes', $this->draft([$fixed, $option]))->assertCreated()->assertJsonPath('excl_cents', 1000 + 3000 + 2292));
        $this->accept($id, []);
        $this->actingAs(User::factory()->withRights('beheer')->create())->getJson('/api/quotes/'.$id)->assertOk()
            ->assertJsonPath('excl_cents', 1000 + 2292)->assertJsonPath('installation.result.loose.amount_cents', 2292);
    }

    /**
     * The customer turns a linked option on or off after the last save: the fixed labour post must not hold its hours.
     *
     * @param  list<string>  $chosen
     */
    #[TestWith([true, [], 1000 + 2292])]
    #[TestWith([false, ['b'], 1000 + 3000 + 2292])]
    public function test_a_fixed_labour_post_never_counts_a_linked_option(bool $selected, array $chosen, int $total): void
    {
        $this->beheer();
        $this->settings(['hourly_rate_cents' => 5500]);
        [$fixed, $option] = $this->fixedLineAndOption($selected);
        $labour = ['key' => 'werk', 'description' => 'Arbeid', 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'arbeid', 'post' => ['kind' => 'werk', 'links' => ['a', 'b']]];
        $id = $this->id($this->postJson('/api/quotes', $this->draft([$fixed, $option, $labour]))->assertCreated()
            ->assertJsonPath('lines.2.amount_cents', 2292)->assertJsonPath('lines.2.post.links', ['a']));
        $this->accept($id, $chosen);
        $this->actingAs(User::factory()->withRights('beheer')->create())->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('excl_cents', $total);
    }

    public function test_an_optional_labour_post_always_holds_the_hours_of_its_option(): void
    {
        $this->beheer();
        $this->settings(['hourly_rate_cents' => 5500]);
        foreach ([true, false] as $selected) {
            [$fixed, $option] = $this->fixedLineAndOption($selected);
            $post = static fn (string $key, bool $optional): array => ['key' => $key, 'description' => 'Arbeid '.$key, 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'arbeid', 'optional' => $optional, 'selected' => $selected, 'post' => ['kind' => 'werk', 'links' => ['b']]];
            // The fixed post names the option first, but leaves it to the optional one.
            $this->postJson('/api/quotes/preview', $this->draft([$fixed, $option, $post('vast', false), $post('optie', true)]))->assertOk()
                ->assertJsonPath('lines.2.amount_cents', 0)->assertJsonPath('lines.3.amount_cents', 5500);
        }
    }

    public function test_every_part_of_a_post_shows_its_labour_and_the_parts_add_up_to_the_post(): void
    {
        $this->beheer();
        $this->settings(['hourly_rate_cents' => 5500]);
        $part = static fn (string $key, int $price, int $minutes): array => ['key' => $key, 'kind' => 'artikel', 'description' => $key, 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => $price, 'minutes_hundredths' => $minutes, 'time_manual' => true];
        $post = ['kind' => 'materiaal_werk', 'parts' => [$part('pomp', 8292, 2500), $part('koppeling', 330, 500)]];
        $this->postJson('/api/quotes/preview', $this->draft([$this->postLine('Afslag vervangen', $post)]))->assertOk()->assertJsonPath('lines.0.amount_cents', 11372)
            ->assertJsonPath('lines.0.calc.parts.pomp.labour_cents', 2292)->assertJsonPath('lines.0.calc.parts.koppeling.labour_cents', 458)->assertJsonPath('lines.0.calc.other_labour_cents', 0)
            ->assertJsonPath('lines.0.calc.parts.pomp.total_cents', 10584)->assertJsonPath('lines.0.calc.parts.koppeling.total_cents', 788)->assertJsonPath('lines.0.calc.difference_cents', 0);
        // Typed hours, the correction and a typed amount are the difference, so everything adds up to the post.
        $this->postJson('/api/quotes/preview', $this->draft([$this->postLine('Afslag', [...$post, 'expected_minutes_hundredths' => 6000])], ['correction_bp' => 1000]))->assertOk()
            ->assertJsonPath('lines.0.amount_cents', 8622 + 5500 + 550)->assertJsonPath('lines.0.calc.difference_cents', 8622 + 6050 - 11372);
        $this->postJson('/api/quotes/preview', $this->draft([$this->postLine('Afslag', [...$post, 'amount_cents' => 12000])]))->assertOk()->assertJsonPath('lines.0.calc.difference_cents', 628);
        // With a time per unit the times of the articles do not count: that labour belongs to no part.
        $this->postJson('/api/quotes/preview', $this->draft([$this->postLine('Zone', [...$post, 'quantity' => '2', 'unit_minutes_hundredths' => 6000])]))->assertOk()
            ->assertJsonPath('lines.0.calc.parts.pomp.labour_cents', 0)->assertJsonPath('lines.0.calc.other_labour_cents', 11000);
    }

    public function test_the_stock_of_an_article_is_for_who_may_see_stock(): void
    {
        $this->beheer();
        $article = $this->article('PRESS.13A');
        $ask = fn (): TestResponse => $this->postJson('/api/quotes/article-facts', ['article_ids' => [$article->id], 'kind' => 'installatie'])->assertOk();
        $ask()->assertJsonPath('data.0.stock', 0);
        $this->actingAs(User::factory()->withRights('offertes.inzien')->create());
        $ask()->assertJsonPath('data.0.stock', null);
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

    public function test_travel_without_a_line_to_spread_over_becomes_its_own_line(): void
    {
        $this->beheer();
        $this->settings(['km_rate_cents' => 50]);
        $variants = [
            [...$this->postLine('Variant A', ['kind' => 'werk', 'amount_cents' => 100000]), 'optional' => true, 'selected' => true],
            [...$this->postLine('Variant B', ['kind' => 'werk', 'amount_cents' => 200000]), 'optional' => true, 'selected' => false],
        ];
        $travel = ['mode' => 'verdelen', 'km_hundredths' => 10000, 'minutes_hundredths' => 0, 'days' => 2];

        $made = $this->postJson('/api/quotes', $this->draft($variants, ['travel' => $travel]))->assertCreated()
            ->assertJsonPath('installation.result.travel.amount_cents', 10000)->assertJsonPath('excl_cents', 110000);
        $this->assertSame(1, DB::table('quote_lines')->where('quote_id', $this->id($made))->where('line_key', 'reiskosten')->where('optional', false)->count());
    }

    public function test_the_planning_shows_travel_and_total_time_and_leaves_the_price_alone(): void
    {
        $this->beheer();
        $work = fn (int $minutes): array => [$this->postLine('Werk', ['kind' => 'werk', 'expected_minutes_hundredths' => $minutes])];
        $travel = ['mode' => 'niet', 'minutes_hundredths' => 9000];
        // 0,5 h on site + one visit of 1,5 h there and back = 2,0 h, also when the travel is not charged.
        $this->postJson('/api/quotes/preview', $this->draft($work(3000), ['travel' => $travel]))->assertOk()->assertJsonPath('excl_cents', 2750)
            ->assertJsonPath('installation.result.expected_minutes_hundredths', 3000)
            ->assertJsonPath('installation.result.planning', ['onsite_minutes_hundredths' => 3000, 'travel_minutes_hundredths' => 9000, 'total_minutes_hundredths' => 12000, 'days' => 1, 'installers' => 1]);
        // Two installers share 48 h and travel together: 24 h + 3 x 1,5 h. Typed days are the visits.
        $this->postJson('/api/quotes/preview', $this->draft($work(288000), ['travel' => [...$travel, 'installers' => 2]]))->assertOk()
            ->assertJsonPath('installation.result.planning.travel_minutes_hundredths', 27000)->assertJsonPath('installation.result.planning.total_minutes_hundredths', 144000 + 27000);
        $this->postJson('/api/quotes/preview', $this->draft($work(288000), ['travel' => [...$travel, 'days' => 2]]))->assertOk()->assertJsonPath('installation.result.planning.travel_minutes_hundredths', 18000);
    }

    public function test_the_time_in_the_workshop_leaves_the_site_and_never_changes_the_price_or_what_the_customer_sees(): void
    {
        $this->beheer();
        $this->settings(['km_rate_cents' => 50]);
        $pipe = $this->article('PE.25');
        $part = ['key' => 'buis', 'kind' => 'artikel', 'article_id' => $pipe->id, 'description' => 'Leiding', 'quantity' => '4', 'unit' => 'm', 'unit_price_cents' => 100, 'minutes_hundredths' => 0, 'time_manual' => true];
        $loose = [...$this->material($pipe, '2', 'los'), 'time_manual' => true, 'minutes_hundredths' => 0];
        $free = ['key' => 'vrij', 'description' => 'Swing joint', 'quantity' => '40', 'unit' => 'st', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'materiaal'];
        $draft = fn (?int $workshop, bool $prefab): array => ['intro' => 'Beste klant', 'terms' => 'Volgens afspraak'] + $this->draft([
            [...$this->postLine('Montage', ['kind' => 'materiaal_werk', 'expected_minutes_hundredths' => 60000, 'show_contents' => true, 'parts' => [[...$part, 'prefab' => $prefab]]]), 'key' => 'montage'],
            [...$loose, 'prefab' => $prefab], [...$free, 'prefab' => $prefab],
        ], ['workshop_minutes_hundredths' => $workshop, 'travel' => ['mode' => 'verdelen', 'km_hundredths' => 4000, 'minutes_hundredths' => 6000]]);

        $id = $this->id($this->postJson('/api/quotes', $draft(null, false))->assertCreated()->assertJsonPath('installation.workshop_minutes_hundredths', null));
        $before = $this->getJson('/api/quotes/'.$id)->assertOk();
        $public = $this->publicText($id);

        // 10,0 h expected, 3,0 h in the workshop: 7,0 h on site, on one day instead of two.
        $after = $this->putJson('/api/quotes/'.$id, $draft(18000, true))->assertOk()->assertJsonPath('installation.workshop_minutes_hundredths', 18000)
            ->assertJsonPath('installation.result.expected_minutes_hundredths', 60000)
            ->assertJsonPath('installation.result.planning', ['onsite_minutes_hundredths' => 42000, 'travel_minutes_hundredths' => 6000, 'total_minutes_hundredths' => 48000, 'days' => 1, 'installers' => 1])
            ->assertJsonPath('lines.0.post.parts.0.prefab', true)->assertJsonPath('lines.1.prefab', true)->assertJsonPath('lines.2.prefab', true);
        foreach (['excl_cents', 'vat_cents', 'total_cents', 'installation.result.travel', 'installation.result.own_crew_result', 'installation.result.labour_cents'] as $same) {
            $this->assertSame($before->json($same), $after->json($same), $same);
        }
        $this->assertSame($public, $this->publicText($id));
        $this->assertStringNotContainsString('prefab', $public);

        // More than the expected time is allowed, a client that does not know the field keeps it, and a copy has it too.
        $this->postJson('/api/quotes/preview', $draft(66000, false))->assertOk()->assertJsonPath('installation.result.planning.onsite_minutes_hundredths', 0)->assertJsonPath('installation.result.planning.travel_minutes_hundredths', 0);
        $unaware = $draft(null, true);
        unset($unaware['installation']['workshop_minutes_hundredths']);
        $this->putJson('/api/quotes/'.$id, $unaware)->assertOk()->assertJsonPath('installation.workshop_minutes_hundredths', 18000);
        $this->postJson('/api/quotes/'.$id.'/copy')->assertCreated()->assertJsonPath('installation.workshop_minutes_hundredths', 18000)->assertJsonPath('lines.2.prefab', true);
        $this->postJson('/api/quotes/preview', $draft(-1, false))->assertUnprocessable()->assertJsonValidationErrors('installation.workshop_minutes_hundredths');

        // A quote from before the planning existed gets it from its hours and days.
        DB::table('quotes')->where('id', $id)->update(['installation' => DB::raw("(installation #- '{result,planning}') #- '{workshop_minutes_hundredths}'")]);
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('installation.result.planning.total_minutes_hundredths', 60000 + 2 * 6000);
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

    public function test_a_template_with_choice_fields_gives_combinations_with_the_time_of_the_chosen_sprinkler(): void
    {
        $this->beheer();
        $category = (new Category)->forceFill(['name' => 'Sproeiers', 'level' => 1, 'sort' => 1]);
        $category->save();
        $short = $this->article('RB.1804', 400, ['sale_price_cents' => 500, 'category_id' => $category->id, 'install_minutes_hundredths' => 1500]);
        $tall = $this->article('RB.1812', 900, ['sale_price_cents' => 1000, 'category_id' => $category->id]);
        $nozzle = $this->article('RB.15VAN', 100, ['sale_price_cents' => 200]);
        $other = $this->article('RB.8VAN', 100, ['sale_price_cents' => 200]);
        $elbow = $this->article('KNIE.16', 50, ['sale_price_cents' => 100, 'install_minutes_hundredths' => 900]);
        (new ArticleRelated)->forceFill(['article_id' => $nozzle->id, 'related_id' => $short->id, 'sort' => 1])->save();
        $choices = [
            ['key' => 'sproeier', 'name' => 'Sproeier', 'category_id' => $category->id, 'default_article_id' => $short->id, 'quantity_hundredths' => 100],
            ['key' => 'kop', 'name' => 'Sproeikop', 'article_ids' => [$nozzle->id, $other->id], 'default_article_id' => $nozzle->id, 'quantity_hundredths' => 100],
            ['key' => 'koppeling', 'name' => 'Koppeling', 'article_ids' => [$elbow->id], 'default_article_id' => $elbow->id, 'quantity_hundredths' => 200],
        ];
        $answer = $this->putJson('/api/quotes/installation-templates', ['template' => [
            'name' => 'Pop-up sproeiers', 'kind' => 'materiaal_werk', 'unit' => 'stuk', 'unit_minutes_hundredths' => 2000, 'unit_amount_cents' => 999, 'time_choice' => 'sproeier', 'choices' => $choices,
            'parts' => [['kind' => 'kosten', 'description' => 'Klein materiaal', 'quantity' => '1', 'unit_price_cents' => 50]],
        ]])->assertOk()->assertJsonPath('templates.5.time_choice', 'sproeier')->assertJsonPath('templates.5.choices.1.article_ids', [$nozzle->id, $other->id])
            // The price follows from what is chosen, never a fixed one.
            ->assertJsonPath('templates.5.unit_amount_cents', null)->assertJsonPath('categories.0', ['id' => $category->id, 'name' => 'Sproeiers']);
        $id = $answer->json('templates.5.id');
        $this->assertIsString($id);

        // What can be chosen, and what goes with which sprinkler.
        $this->postJson('/api/quotes/installation-choices', ['choices' => $choices, 'time_choice' => 'sproeier'])->assertOk()
            ->assertJsonPath('data.0.options.*.id', [$short->id, $tall->id])->assertJsonPath('data.0.options.*.minutes_hundredths', [1500, null])
            ->assertJsonPath('data.1.options.0.fits', [$short->id])->assertJsonPath('data.1.options.1.fits', [])->assertJsonPath('data.2.options.0.unit_price_cents', 100);

        $made = $this->postJson('/api/quotes/installation-templates/'.$id.'/post', ['quantity' => '3'])->assertOk()
            ->assertJsonPath('post.rows.0.quantity_hundredths', 300)->assertJsonPath('post.parts.*.quantity', ['3', '3', '6', '3'])->assertJsonPath('post.parts.0.article_id', $short->id);
        $post = $made->json('post');
        $this->assertIsArray($post);
        [$rows, $parts] = [$post['rows'], $post['parts']];
        $this->assertIsArray($rows);
        $this->assertIsArray($parts);
        // "+ Andere combinatie": 2 of the tall one in the same post, still without a time of its own.
        $rows[] = ['key' => 'rij2', 'quantity_hundredths' => 200];
        foreach ([[$tall, 'sproeier', '2', 1000], [$other, 'kop', '2', 200], [$elbow, 'koppeling', '4', 100]] as [$article, $choice, $quantity, $price]) {
            $parts[] = ['kind' => 'artikel', 'article_id' => $article->id, 'code' => $article->code, 'description' => $article->name, 'quantity' => $quantity, 'unit_price_cents' => $price, 'row' => 'rij2', 'choice' => $choice, 'per_unit_hundredths' => 100];
        }
        $draft = $this->draft([$this->postLine('Pop-up sproeiers leveren en aanbrengen', ['choices' => $post['choices'], 'time_choice' => $post['time_choice'], 'unit' => 'stuk', 'unit_minutes_hundredths' => 2000, 'rows' => $rows, 'parts' => $parts])], []);
        // 3 x 15 + 2 x the default of 20; the elbow has a time, but the set counts once.
        $this->postJson('/api/quotes/preview', $draft)->assertOk()->assertJsonPath('lines.0.calc.normal_minutes_hundredths', 8500)->assertJsonPath('lines.0.calc.missing', 1);

        // The same field as on the article: 25 minutes there, 95 minutes here.
        $this->putJson('/api/quotes/article-times/'.$tall->id, ['minutes_hundredths' => 2500, 'replace' => true])->assertOk();
        $this->assertSame(2500, $tall->refresh()->install_minutes_hundredths);
        $quote = $this->postJson('/api/quotes', $draft)->assertCreated()->assertJsonPath('lines.0.calc.normal_minutes_hundredths', 9500)->assertJsonPath('lines.0.calc.missing', 0)
            // 3 x (5 + 2 + 2 x 1 + 0,50) and 2 x (10 + 2 + 2 x 1).
            ->assertJsonPath('lines.0.calc.material_cents', 2700 + 2800)->assertJsonPath('lines.0.calc.rows.rij2', ['amount_cents' => 2800, 'minutes_hundredths' => 5000])->assertJsonPath('lines.0.calc.other_cents', 150)
            ->assertJsonPath('lines.0.post.quantity', '5')->assertJsonPath('lines.0.post.rows.1.key', 'rij2')->assertJsonPath('lines.0.post.parts.4.choice', 'sproeier');

        $saved = $this->id($quote);
        $public = $this->publicText($saved);
        $this->assertStringContainsString('Pop-up sproeiers leveren en aanbrengen', $public);
        $this->assertStringNotContainsString('RB.1812', $public);
        $this->postJson('/api/quotes/'.$saved.'/status', ['status' => 'akkoord'])->assertOk();
        $work = app(QuoteWorkOrderSource::class)->forWorkOrder($saved);
        $behind = $work['lines'][0]['post'] ?? null;
        $this->assertNotNull($behind);
        $this->assertSame(9500, $behind['normal_minutes']);
        $this->assertSame(['RB.1804' => 300, 'RB.15VAN' => 300, 'RB.1812' => 200, 'RB.8VAN' => 200], array_diff_key(array_column($behind['materials'], 'quantity_hundredths', 'code'), ['KNIE.16' => 0]));
    }

    public function test_a_part_of_a_combination_that_is_gone_is_an_ordinary_part_again(): void
    {
        $post = InstallationInput::post(['choices' => [['key' => 'a', 'name' => 'Sproeier']], 'rows' => [['key' => 'r1', 'quantity_hundredths' => 100]], 'time_choice' => 'weg', 'parts' => [
            ['description' => 'Blijft', 'row' => 'r1', 'choice' => 'a', 'per_unit_hundredths' => 100], ['description' => 'Los', 'row' => 'r2', 'choice' => 'a', 'per_unit_hundredths' => 100],
        ]]);
        $this->assertSame('a', $post['time_choice']);
        $this->assertSame(['r1', null], array_column($post['parts'], 'row'));
        $this->assertSame(['a', null], array_column($post['parts'], 'choice'));
        $this->assertSame([], InstallationInput::post([...$post, 'kind' => 'werk'])['rows']);
    }

    public function test_the_choices_need_sign_in_a_right_and_valid_input(): void
    {
        $this->postJson('/api/quotes/installation-choices')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('klanten')->create());
        $this->postJson('/api/quotes/installation-choices')->assertForbidden();
        $this->beheer();
        $this->postJson('/api/quotes/installation-choices', ['choices' => [['key' => 'a']]])->assertUnprocessable()->assertJsonValidationErrorFor('choices.0.name');
        $article = $this->article('SPR.1', 100, ['sale_price_cents' => 500]);
        $body = ['choices' => [['key' => 'a', 'name' => 'Sproeier', 'article_ids' => [$article->id]]]];
        $this->postJson('/api/quotes/installation-choices', ['choices' => [['key' => 'a b', 'name' => 'Sproeier']]])->assertUnprocessable()->assertJsonValidationErrorFor('choices.0.key');

        // Another organisation: its category and articles give nothing to choose.
        $category = (new Category)->forceFill(['name' => 'Sproeiers', 'level' => 1, 'sort' => 1]);
        $category->save();
        $foreign = $this->article('SPR.2', 100, ['sale_price_cents' => 700, 'category_id' => $category->id]);
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('articles')->where('id', $foreign->id)->update(['tenant_id' => $other, 'category_id' => null]);
        DB::table((new Category)->getTable())->where('id', $category->id)->update(['tenant_id' => $other]);
        DB::table('articles')->where('id', $foreign->id)->update(['category_id' => $category->id]);
        $this->postJson('/api/quotes/installation-choices', ['choices' => [
            ['key' => 'a', 'name' => 'Sproeier', 'article_ids' => [$foreign->id]], ['key' => 'b', 'name' => 'Kop', 'category_id' => $category->id],
        ]])->assertOk()->assertJsonPath('data.0.options', [])->assertJsonPath('data.1.options', []);

        // Prices of articles only for whoever may see them.
        $this->actingAs(User::factory()->withRights('offertes.inzien')->create());
        $this->postJson('/api/quotes/installation-choices', $body)->assertOk()->assertJsonPath('data.0.options.0.code', 'SPR.1')->assertJsonMissingPath('data.0.options.0.unit_price_cents');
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
        $this->postJson('/api/quotes/preview', $draft)->assertOk()->assertJsonPath('margin.lines.0.margin.cost_cents', 69000)
            ->assertJsonPath('margin.travel_cost_cents', 9000)->assertJsonPath('margin.cost_cents', 78000)->assertJsonPath('margin.margin_cents', 112000 - 78000);
    }

    public function test_contract_of_an_installation_quote_for_its_screen(): void
    {
        $this->beheer()->forceFill(['name' => 'Beheerder'])->save();
        $line = [...$this->postLine('Pomp plaatsen', ['kind' => 'materiaal_werk', 'show_contents' => true, 'parts' => [
            ['key' => 'part-1', 'kind' => 'artikel', 'code' => 'POMP.1', 'description' => 'Pomp 230V', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 34567, 'minutes_hundredths' => 1234],
            ['key' => 'part-2', 'kind' => 'kosten', 'description' => 'Minikraan', 'quantity' => '1', 'unit_price_cents' => 15000],
        ]]), 'key' => 'line-1'];
        $this->assertContract('quote-installation-preview', $this->postJson('/api/quotes/preview', $this->draft([$line])));
        $this->assertContract('quote-installation-created', $this->postJson('/api/quotes', $this->draft([$line])));
    }

    public function test_the_customer_reads_the_contents_of_a_post_only_when_they_are_shown_and_never_a_price(): void
    {
        $this->beheer();
        $pump = $this->article('POMP.1');
        $pipe = $this->article('PE.25');
        $part = static fn (Article $article, string $name, string $quantity, string $unit, array $more = []): array => [
            'kind' => 'artikel', 'article_id' => $article->id, 'code' => $article->code, 'description' => $name, 'quantity' => $quantity, 'unit' => $unit, 'unit_price_cents' => 34567, 'minutes_hundredths' => 1234, 'note' => 'let op', ...$more,
        ];
        $post = ['kind' => 'materiaal_werk', 'expected_minutes_hundredths' => 36000, 'parts' => [
            $part($pump, 'Pomp 230V', '1', 'st'), $part($pipe, 'Leiding 25 mm', '2,5', 'm'), $part($pipe, 'Leiding 25 mm', '1', 'm'), $part($pump, 'Fittingen', '6', 'st', ['article_id' => null, 'code' => null, 'hidden' => true]),
            ['kind' => 'kosten', 'description' => 'Minikraan', 'quantity' => '1', 'unit_price_cents' => 15000], ['kind' => 'arbeid', 'description' => 'Inregelen', 'quantity' => '1', 'minutes_hundredths' => 6000],
        ]];
        $work = ['kind' => 'werk', 'quantity' => '40', 'unit' => 'm', 'expected_minutes_hundredths' => 48000, 'show_contents' => true];
        $lines = [$this->postLine('Pomp plaatsen', [...$post, 'show_contents' => true]), $this->postLine('Sleuven maken', $work), $this->postLine('Extra uren', [...$work, 'unit' => 'uur']), $this->postLine('Stil', $post)];
        $shown = [['quantity' => '1', 'unit' => 'st', 'name' => 'Pomp 230V'], ['quantity' => '3.5', 'unit' => 'm', 'name' => 'Leiding 25 mm']];

        $this->postJson('/api/quotes/preview', $this->draft($lines))->assertOk()->assertJsonPath('lines.0.contents', $shown);
        // Also with only a total: what is in it, still without a price per line.
        $made = $this->postJson('/api/quotes', [...$this->draft($lines), 'layout' => 'totaal'])->assertCreated()->assertJsonPath('lines.0.contents', $shown)
            ->assertJsonPath('lines.0.post.show_contents', true)->assertJsonPath('lines.0.post.parts.3.hidden', true)->assertJsonPath('lines.3.post.show_contents', false);
        $id = $this->id($made);
        $public = $this->publicText($id);
        foreach ([$shown, [['quantity' => '40', 'unit' => 'm', 'name' => 'Sleuven maken']]] as $contents) {
            $this->assertStringContainsString('"contents":'.json_encode($contents), $public);
        }
        $this->assertSame(2, substr_count($public, '"contents":[]'));
        $pdf = PdfText::of((string) $this->get('/api/quotes/'.$id.'/pdf')->assertOk()->getContent());
        $this->assertStringContainsString('1 st Pomp 230V', $pdf);
        $this->assertStringContainsString('3,5 m Leiding 25 mm', $pdf);

        // The invoice names it under the post, as text without an amount.
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $invoice = $this->postJson('/api/quotes/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoice);
        $detail = $this->getJson('/api/invoices/'.$invoice)->assertOk()->assertJsonPath('excl_cents', $made->json('excl_cents'));
        $this->assertSame(['Pomp plaatsen', '– 1 st Pomp 230V', '– 3,5 m Leiding 25 mm', 'Sleuven maken', '– 40 m Sleuven maken', 'Extra uren', 'Stil'], $detail->json('lines.*.description'));
        $this->postJson('/api/invoices/'.$invoice.'/finalize')->assertOk();
        $paper = PdfText::of((string) $this->get('/api/invoices/'.$invoice.'/pdf')->assertOk()->getContent());
        foreach ([$public, $pdf, $paper] as $text) {
            foreach (['Fittingen', 'Minikraan', 'Inregelen', 'let op', '345,67', '34567', 'minutes', '"post":', '"calc":'] as $hidden) {
                $this->assertStringNotContainsString($hidden, $text);
            }
        }
    }

    public function test_the_final_invoice_of_the_work_order_names_the_contents_too(): void
    {
        $this->beheer();
        $line = $this->postLine('Pomp plaatsen', ['kind' => 'materiaal_werk', 'show_contents' => true, 'amount_cents' => 50000, 'parts' => [['kind' => 'artikel', 'description' => 'Pomp 230V', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 100]]]);
        $id = $this->id($this->postJson('/api/quotes', $this->draft([$line]))->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $final = app(QuoteWorkOrderSource::class)->finalInvoiceDraft($id);
        $this->assertSame(['Pomp plaatsen', '– 1 st Pomp 230V'], array_column($final['draft']['lines'] ?? [], 'description'));
    }

    public function test_showing_the_contents_changes_the_version_the_customer_accepts(): void
    {
        $this->beheer();
        $post = ['kind' => 'materiaal_werk', 'amount_cents' => 50000, 'parts' => [['key' => 'a', 'kind' => 'artikel', 'description' => 'Pomp 230V', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 100]]];
        $line = ['key' => 'pomp', ...$this->postLine('Pomp plaatsen', $post)];
        $id = $this->id($this->postJson('/api/quotes', $this->draft([$line]))->assertCreated());
        $version = fn (): mixed => (new Collection((array) json_decode($this->publicText($id), true)))->get('version');
        $this->putJson('/api/quotes/'.$id, $this->draft([$line]))->assertOk();
        $plain = $version();
        $this->putJson('/api/quotes/'.$id, $this->draft([[...$line, 'post' => [...$post, 'show_contents' => true]]]))->assertOk();
        $this->assertNotSame($plain, $version());
        $this->putJson('/api/quotes/'.$id, $this->draft([$line]))->assertOk();
        $this->assertSame($plain, $version());
    }

    public function test_a_template_hands_its_choice_to_show_the_contents_to_the_post(): void
    {
        $this->beheer();
        $template = ['id' => 'pomp-plaatsen', 'name' => 'Pomp plaatsen', 'kind' => 'materiaal_werk', 'unit' => 'stuk', 'show_contents' => true, 'parts' => [['key' => 'klein', 'kind' => 'artikel', 'description' => 'Fittingen', 'quantity' => '6', 'hidden' => true]]];
        $list = $this->putJson('/api/quotes/installation-templates', ['template' => $template])->assertOk()->json('templates');
        $this->assertIsArray($list);
        $this->assertSame(true, array_column($list, 'show_contents', 'id')['pomp-plaatsen'] ?? null);
        $this->postJson('/api/quotes/installation-templates/pomp-plaatsen/post', ['quantity' => '1'])->assertOk()
            ->assertJsonPath('post.show_contents', true)->assertJsonPath('post.parts.0.hidden', true);
    }

    public function test_the_address_is_a_work_address_on_an_installation_quote_only(): void
    {
        $this->beheer();
        $pipe = $this->article('PE.25');
        $draft = [...$this->draft([$this->material($pipe, '1', 'a')]), 'delivery_same' => false, 'delivery_address' => "Hoofdstraat 1\n8071 AB Nunspeet"];
        $id = $this->id($this->postJson('/api/quotes', $draft)->assertCreated());
        $pdf = fn (): string => PdfText::of((string) $this->get('/api/quotes/'.$id.'/pdf')->assertOk()->getContent());
        $this->assertStringContainsString('Werkadres', $pdf());
        $this->assertStringNotContainsString('Afleveradres', $pdf());
        $this->assertStringContainsString('"kind":"installatie"', $this->publicText($id));

        $this->putJson('/api/quotes/'.$id, [...$draft, 'kind' => 'handel'])->assertOk()->assertJsonPath('delivery_address', $draft['delivery_address']);
        $this->assertStringContainsString('Afleveradres', $pdf());
        $this->assertStringNotContainsString('Werkadres', $pdf());
    }

    public function test_the_categories_of_a_template_stand_in_the_order_of_the_tree(): void
    {
        $this->beheer();
        $make = static function (string $name, int $sort, ?Category $parent = null): Category {
            $category = new Category;
            $category->forceFill(['name' => $name, 'level' => $parent === null ? 1 : $parent->level + 1, 'sort' => $sort, 'parent_id' => $parent?->id])->save();

            return $category;
        };
        $second = $make('Aansluiting', 2);
        $first = $make('Sproeiers', 1);
        $make('Pop-up', 2, $first);
        $make('Turbine', 1, $first);
        $make('Koppeling', 1, $second);

        $this->assertSame(['Sproeiers', 'Sproeiers > Turbine', 'Sproeiers > Pop-up', 'Aansluiting', 'Aansluiting > Koppeling'],
            $this->getJson('/api/quotes/installation-templates')->assertOk()->json('categories.*.name'));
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

    /** What the customer gets to see of a quote. */
    private function publicText(string $quoteId): string
    {
        $url = $this->postJson('/api/quotes/'.$quoteId.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);

        return (string) $this->getJson('/api/public/quote', ['X-Offerte-Token' => substr($url, (int) strpos($url, '#t=') + 3)])->assertOk()->getContent();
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

    /**
     * A fixed line of 25 minutes (key a) and an option of 60 minutes (key b).
     *
     * @return array{array<string, mixed>, array<string, mixed>}
     */
    private function fixedLineAndOption(bool $selected): array
    {
        return [
            [...$this->material($this->article('VAST.'.(int) $selected, 100, ['install_minutes_hundredths' => 2500]), '1', 'a'), 'unit_price_cents' => 1000],
            [...$this->material($this->article('OPTIE.'.(int) $selected, 100, ['install_minutes_hundredths' => 6000]), '1', 'b'), 'unit_price_cents' => 3000, 'optional' => true, 'selected' => $selected],
        ];
    }

    /**
     * The customer accepts the quote on the public page with these options.
     *
     * @param  list<string>  $options
     */
    private function accept(string $id, array $options): void
    {
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);
        $token = ['X-Offerte-Token' => substr($url, (int) strpos($url, '#t=') + 3)];
        $version = $this->getJson('/api/public/quote', $token)->assertOk()->json('version');
        $signature = 'data:image/png;base64,'.base64_encode((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true).str_repeat('x', 200));
        $this->postJson('/api/public/quote/respond', ['answer' => 'akkoord', 'name' => 'Jan Tuin', 'terms' => true, 'signature' => $signature, 'options' => $options, 'version' => $version], $token)->assertOk();
    }
}
