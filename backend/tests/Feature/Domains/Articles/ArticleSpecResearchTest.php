<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Specs\ArticleSpecResearcher;
use App\Domains\Articles\Specs\LookupArticleSpecsJob;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Looking up specifications on the internet with the organisation's AI: only what a page from the search results
 * proves is added, own specifications are never overwritten, and the failures are readable.
 */
final class ArticleSpecResearchTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @var array<mixed> */
    public array $answer = [];

    /** @var list<string> */
    public array $urls = ['https://www.bosta.com/p/pgp-ultra'];

    public ?OrderDocumentFailed $failure = null;

    public ?\RuntimeException $crash = null;

    /** @var list<array{label: string, value: string}> */
    public array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(ArticleSpecResearcher::class, new class($test) implements ArticleSpecResearcher
        {
            public function __construct(private readonly ArticleSpecResearchTest $test) {}

            public function research(string $apiKey, string $model, array $fields): array
            {
                $this->test->sent = $fields;
                if ($this->test->crash !== null) {
                    throw $this->test->crash;
                }
                if ($this->test->failure !== null) {
                    throw $this->test->failure;
                }

                return ['answer' => $this->test->answer, 'urls' => $this->test->urls, 'model' => $model];
            }
        });
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiEnabled', true);
    }

    /** @param array<string, mixed> $extra */
    private function article(array $extra = []): Article
    {
        $article = new Article;
        $article->forceFill([...['code' => 'ZOEK.1', 'name' => 'Sproeier', 'unit' => 'st', 'vat_rate' => 21], ...$extra])->save();

        return $article;
    }

    public function test_rights_and_unknown_article(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson("/api/articles/{$id}/specs/lookup")->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson("/api/articles/{$id}/specs/lookup")->assertForbidden();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson("/api/articles/{$id}/specs/lookup")->assertNotFound();
    }

    public function test_only_proven_new_specifications_from_returned_pages_are_added(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $brand = new Brand;
        $brand->forceFill(['code' => 'HU', 'name' => 'Hunter', 'sort' => 1])->save();
        $article = $this->article(['specifications' => [['name' => 'Materiaal', 'value' => 'Messing']], 'ean' => '8712345678906', 'main_group_id' => $brand->id]);
        $this->answer = ['specifications' => [
            ['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Werkdruk 6 bar'],
            ['name' => 'Materiaal', 'value' => 'Kunststof', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Materiaal kunststof'],
            ['name' => 'Debiet', 'value' => '12 m3/h', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Debiet 10 m3/h'],
            ['name' => 'Gewicht', 'value' => '2 kg', 'source' => 'https://verzonnen.example/p', 'quote' => 'Gewicht 2 kg'],
            ['name' => 'Kleur', 'value' => 'Blauw', 'source' => 'http://www.bosta.com/p/pgp-ultra', 'quote' => 'Kleur blauw'],
        ]];

        $this->postJson("/api/articles/{$article->id}/specs/lookup")->assertOk()
            ->assertJsonPath('added', [['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Werkdruk 6 bar']])
            ->assertJsonPath('skipped', 4);

        // S-04: the found specification is a draft with source and quote, not yet in the specifications of the shop.
        $saved = Article::query()->findOrFail($article->id);
        $this->assertSame([['name' => 'Materiaal', 'value' => 'Messing']], $saved->specifications);
        $this->assertEquals([['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Werkdruk 6 bar']], $saved->specifications_draft);

        // A second lookup does not add the same name again while it waits for a check.
        $this->postJson("/api/articles/{$article->id}/specs/lookup")->assertOk()->assertJsonPath('added', []);
        $this->assertCount(1, Article::query()->findOrFail($article->id)->specifications_draft);
        $this->assertDatabaseHas('ai_usage', ['feature' => 'kenmerken_zoeken']);
        $this->assertContains(['label' => 'Merk', 'value' => 'Hunter'], $this->sent);
        $this->assertContains(['label' => 'EAN', 'value' => '8712345678906'], $this->sent);
    }

    public function test_an_insecure_page_is_never_a_source(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article();
        $this->urls = ['http://www.bosta.com/p/x'];
        $this->answer = ['specifications' => [['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'http://www.bosta.com/p/x', 'quote' => 'Werkdruk 6 bar']]];

        $this->postJson("/api/articles/{$article->id}/specs/lookup")->assertOk()->assertJsonPath('added', [])->assertJsonPath('skipped', 1);
    }

    public function test_the_supplier_number_goes_along(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article();
        $supplier = $this->supplier('Bosta');
        (new ArticleSupplier)->forceFill(['article_id' => $article->id, 'supplier_id' => $supplier->id, 'supplier_sku' => 'PGP-04'])->save();

        $this->postJson("/api/articles/{$article->id}/specs/lookup")->assertOk();
        $this->assertContains(['label' => 'Artikelnummer van de leverancier', 'value' => 'PGP-04'], $this->sent);
    }

    public function test_refused_for_a_sub_article_and_when_ai_is_off_or_not_set_up(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $group = $this->article();
        $sub = new Article;
        $sub->forceFill(['code' => 'SUB.1', 'name' => 'Sub', 'unit' => 'st', 'vat_rate' => 21, 'group_id' => $group->id])->save();
        $this->postJson("/api/articles/{$sub->id}/specs/lookup")->assertUnprocessable()->assertJsonPath('code', 'sub_article');

        app(Settings::class)->set('aiEnabled', false);
        $this->postJson("/api/articles/{$group->id}/specs/lookup")->assertStatus(409)->assertJsonPath('code', 'disabled');
        app(Settings::class)->set('aiEnabled', true);
        app(Settings::class)->set('anthropicApiKey', '');
        $this->postJson("/api/articles/{$group->id}/specs/lookup")->assertStatus(409)->assertJsonPath('code', 'not_configured');
    }

    public function test_a_failing_service_gives_a_readable_error_and_nothing_is_written(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article();
        $this->failure = new OrderDocumentFailed('auth', 'De API-sleutel wordt geweigerd.');
        $this->postJson("/api/articles/{$article->id}/specs/lookup")->assertStatus(502)->assertJsonPath('code', 'auth');
        $this->assertSame([], Article::query()->findOrFail($article->id)->specifications);
    }

    public function test_an_article_of_another_tenant_is_not_found(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = (new Article)->forceFill(['tenant_id' => $other->id, 'code' => 'ANDERS.1', 'name' => 'Van een ander', 'unit' => 'st', 'vat_rate' => 21]);
        $foreign->save();

        $this->postJson("/api/articles/{$foreign->id}/specs/lookup")->assertNotFound();
    }

    public function test_a_bulk_round_looks_up_articles_without_specifications_once(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $first = $this->article(['code' => 'BULK.1']);
        $second = $this->article(['code' => 'BULK.2']);
        $this->article(['code' => 'BULK.3', 'specifications' => [['name' => 'Materiaal', 'value' => 'Messing']]]);
        $this->article(['code' => 'BULK.4', 'archived_at' => now()]);
        $this->answer = ['specifications' => [['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'https://www.bosta.com/p/pgp-ultra', 'quote' => 'Werkdruk 6 bar']]];

        $this->getJson('/api/articles/spec-lookup-run')->assertOk()->assertJsonPath('state', 'idle')->assertJsonPath('pending', 2);
        $this->postJson('/api/articles/spec-lookup-run', ['limit' => 1])->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertOk()
            ->assertJsonPath('state', 'done')->assertJsonPath('total', 1)->assertJsonPath('done', 1)->assertJsonPath('added', 1)->assertJsonPath('pending', 1);
        $this->assertNotNull(Article::query()->findOrFail($first->id)->specs_looked_up_at);
        $this->assertNull(Article::query()->findOrFail($second->id)->specs_looked_up_at);

        // The next round takes the rest; a finished round can be followed by a new one, an empty one is done at once.
        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertJsonPath('total', 1)->assertJsonPath('pending', 0);
        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertJsonPath('state', 'done')->assertJsonPath('total', 0);
    }

    public function test_a_bulk_round_stops_when_the_ceiling_is_reached_and_leaves_the_rest_for_later(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->article(['code' => 'CAP.1']);
        $this->article(['code' => 'CAP.2']);
        app(Settings::class)->set('descriptionBulkDailyItems', 1);
        $this->answer = ['specifications' => []];

        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202);
        $status = $this->getJson('/api/articles/spec-lookup-run')->assertOk();
        $status->assertJsonPath('state', 'stopped')->assertJsonPath('reason', 'daily_limit')->assertJsonPath('failed', 1)->assertJsonPath('pending', 1);
    }

    public function test_a_bulk_round_does_not_use_the_general_ai_ceiling_but_a_single_lookup_does(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $bulk = $this->article(['code' => 'GEN.1']);
        $single = $this->article(['code' => 'GEN.2']);
        app(Settings::class)->set('aiDailyLimit', 0);
        $this->answer = ['specifications' => []];

        $this->postJson('/api/articles/spec-lookup-run', ['limit' => 1])->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertJsonPath('state', 'done')->assertJsonPath('failed', 0);
        $this->assertNotNull(Article::query()->findOrFail($bulk->id)->specs_looked_up_at);
        $this->postJson("/api/articles/{$single->id}/specs/lookup")->assertStatus(429);
    }

    public function test_the_lookup_uses_the_model_of_the_setting_related_ai_model(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article(['code' => 'MOD.1']);
        $this->answer = ['specifications' => []];
        $this->postJson("/api/articles/{$article->id}/specs/lookup")->assertOk()->assertJsonPath('model', 'claude-sonnet-5-5');

        app(Settings::class)->set('relatedAiModel', 'claude-haiku-5-5');
        $this->postJson("/api/articles/{$article->id}/specs/lookup")->assertOk()->assertJsonPath('model', 'claude-haiku-5-5');
    }

    public function test_an_article_that_crashes_is_marked_so_it_does_not_come_first_again(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $crashing = $this->article(['code' => 'CRASH.1']);
        $this->article(['code' => 'CRASH.2']);
        $this->crash = new \RuntimeException('unexpected payload');

        $this->postJson('/api/articles/spec-lookup-run', ['limit' => 1])->assertStatus(202);
        $this->getJson('/api/articles/spec-lookup-run')->assertJsonPath('failed', 1)->assertJsonPath('pending', 1);
        $this->assertNotNull(Article::query()->findOrFail($crashing->id)->specs_looked_up_at);
    }

    public function test_the_round_can_be_stopped_and_only_one_runs_at_a_time(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->article(['code' => 'ONE.1']);
        Queue::fake();

        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202)->assertJsonPath('state', 'running');
        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(409)->assertJsonPath('code', 'already_running');
        $this->postJson('/api/articles/spec-lookup-run/stop')->assertOk()->assertJsonPath('state', 'stopped');
        Queue::assertPushed(LookupArticleSpecsJob::class, 1);
    }

    public function test_a_round_without_progress_for_half_an_hour_can_be_replaced(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->article(['code' => 'ONE.1']);
        Queue::fake();

        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202);
        $this->travel(31)->minutes();
        $this->postJson('/api/articles/spec-lookup-run')->assertStatus(202)->assertJsonPath('state', 'running');
    }

    public function test_bulk_routes_need_the_right(): void
    {
        $this->postJson('/api/articles/spec-lookup-run')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/articles/spec-lookup-run')->assertForbidden();
        $this->postJson('/api/articles/spec-lookup-run/stop')->assertForbidden();
    }
}
