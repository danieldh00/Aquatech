<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Categories\CategoryMerge;
use App\Domains\Articles\Category;
use App\Domains\Articles\PumpCurves\PumpCurve;
use App\Domains\Articles\PumpCurves\PumpCurveReader;
use App\Domains\Articles\Specs\AnthropicArticleSpecReader;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pump curves (Melding: TAK-0637): the switch per category, the points per article and sub-article, and the proposals that
 * the AI reads from the PDFs.
 */
final class PumpCurvesTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @var list<array<string, mixed>> */
    public array $answer = [];

    /** @var array{files: list<array<string, string>>, articles: list<array<string, string>>}|null */
    public ?array $asked = null;

    private Category $main;

    private Category $pumps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->main = $this->category('Bronpompen');
        $this->pumps = new Category;
        $this->pumps->forceFill(['name' => 'Complete bronpompen', 'level' => 2, 'parent_id' => $this->main->id])->save();
    }

    /** @param array<string, mixed> $extra */
    private function article(string $code, array $extra = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Pomp '.$code, 'unit' => 'st', 'vat_rate' => 21, 'category_id' => $this->pumps->id] + $extra)->save();

        return $article;
    }

    /** @return array{Article, Article, Article} the group and its two sub-articles */
    private function series(): array
    {
        $group = $this->article('S4', ['is_group' => true, 'options' => [['name' => 'Variant', 'values' => ['4/9', '4/14']]]]);

        return [$group, $this->article('S4-9', ['group_id' => $group->id, 'sub_values' => ['Variant' => '4/9'], 'sub_sort' => 1]),
            $this->article('S4-14', ['group_id' => $group->id, 'sub_values' => ['Variant' => '4/14'], 'sub_sort' => 2])];
    }

    private function switchOn(): void
    {
        $this->main->forceFill(['pump_curve' => true])->save();
    }

    private function addPdf(Article $article): void
    {
        $content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $this->post("/api/articles/{$article->id}/documents", ['document' => UploadedFile::fake()->createWithContent('serie.pdf', $content)], ['Accept' => 'application/json'])->assertCreated();
    }

    private function fakeReader(): void
    {
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiEnabled', true);
        $test = $this;
        $this->app->instance(PumpCurveReader::class, new class($test) implements PumpCurveReader
        {
            public function __construct(private readonly PumpCurvesTest $test) {}

            public function readCurves(string $apiKey, string $model, array $files, array $articles): array
            {
                $this->test->asked = ['files' => $files, 'articles' => $articles];

                return ['answer' => ['curves' => $this->test->answer], 'model' => $model];
            }
        });
    }

    /**
     * One curve of the AI.
     *
     * @param  array<int|string, string>  $points  flow => head
     * @param  array<string, string>  $extra
     * @return array<string, mixed>
     */
    private static function curve(string $article, array $points, array $extra = []): array
    {
        $flows = array_map('strval', array_keys($points));

        return [
            'article' => $article, 'source' => 'b1', 'row' => 'S4 4/9', 'from' => 'tabel', 'flow_unit' => 'm3/h', 'head_unit' => 'm',
            'flow_row' => 'Q=m3/h '.implode(' ', $flows), 'head_row' => 'S4 4/9 0,75 1 '.implode(' ', $points),
            'points' => array_map(static fn (string $flow, string $head): array => ['flow' => $flow, 'head' => $head], $flows, array_values($points)),
            'certainty' => 'zeker', 'reason' => '', ...$extra,
        ];
    }

    /**
     * @param  list<array<mixed>>  $curves  the answer of the AI
     * @return list<array{points: list<array{flow: float, head: float}>, doubt: string}>
     */
    private function proposals(Article $article, array $curves): array
    {
        /** @var list<array<string, mixed>> $curves */
        $this->answer = $curves;

        /** @var list<array{points: list<array{flow: float, head: float}>, doubt: string}> */
        return $this->postJson("/api/articles/{$article->id}/documents/pump-curves", ['articles' => [$article->id]])->assertOk()->json('proposals');
    }

    public function test_guest_rights_and_other_organisation(): void
    {
        $article = $this->article('P1');
        $path = "/api/articles/{$article->id}/pump-curves";
        $read = "/api/articles/{$article->id}/documents/pump-curves";
        $this->getJson($path)->assertUnauthorized();
        $this->putJson($path, ['curves' => []])->assertUnauthorized();
        $this->postJson($read, [])->assertUnauthorized();

        $this->actingAs(User::factory()->withRights('artikelen.inzien')->create());
        $this->getJson($path)->assertOk();
        $this->putJson($path, ['curves' => []])->assertForbidden();
        $this->postJson($read, ['articles' => [$article->id]])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/articles/'.Str::uuid()->toString().'/pump-curves')->assertNotFound();
        DB::table('articles')->where('id', $article->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson($path)->assertNotFound();
        $this->putJson($path, ['curves' => [$article->id => []]])->assertNotFound();
        $this->postJson($read, ['articles' => [$article->id]])->assertNotFound();
    }

    public function test_the_switch_of_a_category_counts_for_the_categories_below_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('P1');
        $this->getJson("/api/articles/{$article->id}/pump-curves")->assertOk()->assertExactJson(['on' => false, 'rows' => []]);

        $specs = "/api/articles/categories/{$this->main->id}/specs";
        $this->putJson($specs, ['rows' => [], 'pump_curve' => true])->assertOk()->assertJson(['pump_curve' => true, 'pump_curve_from' => null]);
        $this->getJson("/api/articles/categories/{$this->pumps->id}/specs")->assertOk()->assertJson(['pump_curve' => false, 'pump_curve_from' => $this->main->id]);
        $this->getJson("/api/articles/{$article->id}/pump-curves")->assertOk()->assertJson(['on' => true, 'rows' => [['code' => 'P1', 'points' => []]]]);

        // An older open screen does not send the field: the switch stays.
        $this->putJson($specs, ['rows' => []])->assertOk()->assertJson(['pump_curve' => true]);
        $this->putJson($specs, ['rows' => [], 'pump_curve' => 'misschien'])->assertUnprocessable();
        $this->assertSame(1, app(CategoryMerge::class)->plan([$this->main->id], $this->category('Andere pompen')->id)['rules']);
    }

    public function test_points_are_saved_per_variant_and_sorted(): void
    {
        $this->switchOn();
        $this->actingAs(User::factory()->admin()->create());
        [$group, $small, $large] = $this->series();
        $path = "/api/articles/{$group->id}/pump-curves";

        $saved = $this->putJson($path, ['curves' => [$small->id => [['flow' => '1.8', 'head' => '56'], ['flow' => '0', 'head' => '62']], $large->id => [['flow' => 0, 'head' => 96], ['flow' => 5.4, 'head' => 39]]]])->assertOk();
        $this->assertSame(['S4-9', 'S4-14'], array_column((array) $saved->json('rows'), 'code'));
        $this->assertEquals([['flow' => 0, 'head' => 62], ['flow' => 1.8, 'head' => 56]], $saved->json('rows.0.points'));

        // The screen of a sub-article has only its own points, and emptying one leaves the other.
        $own = $this->putJson("/api/articles/{$small->id}/pump-curves", ['curves' => [$small->id => []]])->assertOk();
        $own->assertJsonCount(1, 'rows')->assertJson(['rows' => [['code' => 'S4-9', 'points' => []]]]);
        $this->assertSame([$large->id], PumpCurve::query()->pluck('article_id')->all());
        $this->putJson("/api/articles/{$small->id}/pump-curves", ['curves' => [$large->id => []]])->assertUnprocessable()->assertJsonValidationErrors("curves.{$large->id}");
    }

    public function test_wrong_points_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('P1');
        $path = "/api/articles/{$article->id}/pump-curves";
        $good = [['flow' => 0, 'head' => 62], ['flow' => 1.8, 'head' => 56]];
        // Without the switch there is nothing to save.
        $this->putJson($path, ['curves' => [$article->id => $good]])->assertUnprocessable()->assertJsonValidationErrors("curves.{$article->id}");

        $this->switchOn();
        $field = "curves.{$article->id}";
        foreach ([
            [[['flow' => 0, 'head' => 62]], $field], [[...$good, ['flow' => 1.8, 'head' => 50]], $field],
            [[...$good, ['flow' => -1, 'head' => 50]], $field.'.2.flow'], [[...$good, ['flow' => 2, 'head' => 'veel']], $field.'.2.head'],
            [[...$good, ['flow' => 2]], $field.'.2.head'], [array_fill(0, 41, ['flow' => 1, 'head' => 1]), $field], ['tekst', $field],
        ] as [$points, $error]) {
            $this->putJson($path, ['curves' => [$article->id => $points]])->assertUnprocessable()->assertJsonValidationErrors($error);
        }
        $this->assertSame(0, PumpCurve::query()->count());
    }

    public function test_one_pdf_gives_proposals_for_all_variants_and_stores_nothing(): void
    {
        $this->switchOn();
        $this->fakeReader();
        $this->actingAs(User::factory()->admin()->create());
        [$group, $small, $large] = $this->series();
        $path = "/api/articles/{$group->id}/documents/pump-curves";
        $this->postJson($path, ['articles' => [$small->id]])->assertUnprocessable()->assertJson(['code' => 'no_documents']);
        $this->addPdf($group);

        $this->answer = [self::curve('a1', ['0' => '62', '1.8' => '56', '3,0' => '49']), self::curve('a2', [], ['certainty' => 'rij_onbekend']), self::curve('a9', ['0' => '1', '2' => '0'])];
        $proposals = $this->postJson($path, ['articles' => [$small->id, $large->id, Str::uuid()->toString()]])->assertOk()->json('proposals');
        $this->assertEquals([
            ['article' => $small->id, 'status' => 'found', 'points' => [['flow' => 0, 'head' => 62], ['flow' => 1.8, 'head' => 56], ['flow' => 3, 'head' => 49]], 'source' => 'serie.pdf', 'row' => 'S4 4/9', 'doubt' => ''],
            ['article' => $large->id, 'status' => 'row_unknown', 'points' => [], 'source' => 'serie.pdf', 'row' => 'S4 4/9', 'doubt' => ''],
        ], $proposals);
        $this->assertStringContainsString('"variant":"4/14"', $this->asked['articles'][1]['text'] ?? '');
        $this->assertSame(0, PumpCurve::query()->count());

        // A sub-article reads the PDF of its article group.
        $this->postJson("/api/articles/{$small->id}/documents/pump-curves", ['articles' => [$small->id]])->assertOk()->assertJsonCount(1, 'proposals');
        $this->assertSame('serie.pdf', $this->asked['files'][0]['name'] ?? null);
    }

    public function test_what_is_not_sure_is_marked_or_left_out(): void
    {
        $this->switchOn();
        $this->fakeReader();
        $this->actingAs(User::factory()->admin()->create());
        $article = $this->article('P1');
        $this->addPdf($article);
        $points = ['0' => '62', '30' => '56'];
        $doubt = fn (array ...$curves): string => $this->proposals($article, array_values($curves))[0]['doubt'] ?? '-';

        // Converted here: 30 l/min is 1,8 m³ per hour.
        $this->assertEquals([['flow' => 0, 'head' => 62], ['flow' => 1.8, 'head' => 56]], $this->proposals($article, [self::curve('a1', $points, ['flow_unit' => 'l/min'])])[0]['points'] ?? null);
        $this->assertStringContainsString('getekende grafiek', $doubt(self::curve('a1', $points, ['from' => 'grafiek'])));
        $this->assertSame('Vage scan.', $doubt(self::curve('a1', $points, ['certainty' => 'twijfel', 'reason' => 'Vage scan.'])));
        $this->assertStringContainsString('Niet elk getal', $doubt(self::curve('a1', $points, ['head_row' => 'S4 4/9 62 57'])));
        $this->assertStringContainsString('loopt ergens op', $doubt(self::curve('a1', ['0' => '50', '2' => '60'])));
        $this->assertStringContainsString('dezelfde capaciteit', $doubt(self::curve('a1', ['0' => '62', '1.8' => '56', '1.80' => '49'])));
        $this->assertStringContainsString('andere punten', $doubt(self::curve('a1', $points), self::curve('a1', ['0' => '62', '30' => '40'])));
        // An unknown unit, one point or an unreadable number: nothing to propose.
        $this->assertSame([], $this->proposals($article, [self::curve('a1', $points, ['head_unit' => 'furlong']), self::curve('a1', ['0' => '62']), self::curve('a1', ['0' => '62', '2' => '-'])]));
    }

    public function test_the_request_to_the_ai_service(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['model' => 'x', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => '{"curves":[]}']]])]);
        $file = ['key' => 'b1', 'kind' => 'pdf', 'name' => 'serie.pdf', 'article' => '', 'media_type' => 'application/pdf', 'base64' => 'JVBERg=='];
        $read = app(AnthropicArticleSpecReader::class)->readCurves('sk-ant-test', 'model-x', [$file], [['key' => 'a1', 'text' => '{"artikelcode":"P1"}']]);

        $this->assertSame(['curves' => []], $read['answer']);
        Http::assertSent(static fn (Request $request): bool => data_get($request->data(), 'output_config.format.schema') === AnthropicArticleSpecReader::curveSchema()
            && data_get($request->data(), 'messages.0.content.1.type') === 'document'
            && str_contains((string) json_encode(data_get($request->data(), 'messages.0.content.2.text')), '- a1: '));
    }
}
