<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Related\RelatedResearcher;
use App\Domains\Articles\Specs\BulkDailyQuota;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The AI round that looks up "Past bij" links in the background: only links that a returned page proves and that
 * exist in the assortment are saved, a ceiling and a stop work, and each article is looked up once.
 */
final class RelatedLookupRunTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private const string PAGE = 'https://www.bosta.com/p/pgp-ultra';

    /** @var array<mixed> */
    public array $answer = [];

    public ?OrderDocumentFailed $failure = null;

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(RelatedResearcher::class, new class($test) implements RelatedResearcher
        {
            public function __construct(private readonly RelatedLookupRunTest $test) {}

            public function research(string $apiKey, string $model, array $fields): array
            {
                if ($this->test->failure !== null) {
                    throw $this->test->failure;
                }

                return ['answer' => $this->test->answer, 'urls' => [RelatedLookupRunTest::PAGE], 'model' => $model];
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
        $article->forceFill([...['code' => 'REL.1', 'name' => 'Sproeier', 'unit' => 'st', 'vat_rate' => 21], ...$extra])->save();

        return $article;
    }

    public function test_only_proven_links_to_existing_articles_are_saved_and_each_article_is_looked_up_once(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $housing = $this->article(['code' => 'PGP.1', 'name' => 'Behuizing']);
        $nozzle = $this->article(['code' => 'NOZ.1', 'name' => 'Sproeikop']);
        $this->article(['code' => 'OLD.1', 'name' => 'Oud', 'archived_at' => now()]);
        $this->answer = ['related' => [
            ['code' => 'noz.1', 'name' => '', 'source' => self::PAGE, 'quote' => 'Past met NOZ.1'],
            ['code' => 'ONBEKEND', 'name' => '', 'source' => self::PAGE, 'quote' => 'Past met ONBEKEND'],
            ['code' => 'PGP.1', 'name' => '', 'source' => self::PAGE, 'quote' => 'zichzelf'],
            ['code' => 'OLD.1', 'name' => '', 'source' => self::PAGE, 'quote' => 'archief'],
            ['code' => 'NOZ.1', 'name' => '', 'source' => 'https://verzonnen.example/p', 'quote' => 'andere bron'],
        ]];

        $this->getJson('/api/articles/related-lookup-run')->assertOk()->assertJsonPath('state', 'idle')->assertJsonPath('pending', 3);
        $this->postJson('/api/articles/related-lookup-run', ['limit' => 1])->assertStatus(202);
        $this->getJson('/api/articles/related-lookup-run')->assertOk()
            ->assertJsonPath('state', 'done')->assertJsonPath('total', 1)->assertJsonPath('added', 1)->assertJsonPath('pending', 2);

        $this->assertSame([$nozzle->id], $housing->related()->pluck('related_id')->all());
        $this->assertNotNull(Article::query()->findOrFail($housing->id)->related_looked_up_at);
        $this->assertDatabaseHas('ai_usage', ['feature' => 'past_bij_zoeken']);
    }

    public function test_hand_made_links_keep_their_article_out_of_the_round(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $housing = $this->article(['code' => 'PGP.1']);
        $nozzle = $this->article(['code' => 'NOZ.1']);
        $housing->related()->create(['related_id' => $nozzle->id, 'sort' => 0]);

        $this->getJson('/api/articles/related-lookup-run')->assertJsonPath('pending', 1);
    }

    public function test_the_round_stops_at_the_daily_ceiling_and_leaves_the_rest(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->article(['code' => 'CAP.1']);
        $this->article(['code' => 'CAP.2']);
        app(Settings::class)->set('relatedAiDailyItems', 10);
        $this->answer = ['related' => []];
        // The ceiling has a minimum of 10: use up today's counter first.
        for ($taken = 0; $taken < 10; $taken++) {
            app(BulkDailyQuota::class)->take('relatedAiDailyItems');
        }

        $this->postJson('/api/articles/related-lookup-run')->assertStatus(202);
        $this->getJson('/api/articles/related-lookup-run')->assertOk()
            ->assertJsonPath('state', 'stopped')->assertJsonPath('reason', 'daily_limit')->assertJsonPath('pending', 2);
    }

    public function test_the_round_stops_when_ai_is_off_and_only_one_runs_at_a_time(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->article(['code' => 'ONE.1']);
        app(Settings::class)->set('aiEnabled', false);
        $this->postJson('/api/articles/related-lookup-run')->assertStatus(202);
        $this->getJson('/api/articles/related-lookup-run')->assertJsonPath('state', 'stopped')->assertJsonPath('reason', 'disabled');

        Queue::fake();
        $this->postJson('/api/articles/related-lookup-run')->assertStatus(202)->assertJsonPath('state', 'running');
        $this->postJson('/api/articles/related-lookup-run')->assertStatus(409)->assertJsonPath('code', 'already_running');
        $this->postJson('/api/articles/related-lookup-run/stop')->assertOk()->assertJsonPath('state', 'stopped');
    }

    public function test_the_routes_need_the_right_and_the_module(): void
    {
        $this->postJson('/api/articles/related-lookup-run')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/articles/related-lookup-run')->assertForbidden();
        $this->postJson('/api/articles/related-lookup-run/stop')->assertForbidden();
    }
}
