<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Articles\PumpCurves\PumpCurve;
use App\Domains\Articles\PumpCurves\PumpCurves;
use App\Domains\Articles\PumpCurves\ReadSeriesCurvesJob;
use App\Domains\Articles\PumpCurves\SeriesCurves;
use App\Domains\Articles\SeriesVariants\SeriesReading;
use App\Domains\Articles\SeriesVariants\SeriesVariantReader;
use App\Domains\Articles\Specs\AnthropicArticleSpecReader;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * A new sub-article gets its pump curve from the PDF of the main product by itself (Melding: TAK-0668): one reading for the
 * whole series, only points of a row that is surely its own, and nothing unsure in the webshop.
 */
final class NewSubItemCurvesTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @var list<array<string, mixed>> */
    public array $tables = [];

    /** How often the PDFs were read, and whether the curves were asked. */
    public int $readings = 0;

    public ?bool $asked = null;

    public ?\Throwable $error = null;

    private Article $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->staff()->create());
        $category = $this->category('Bronpompen');
        $category->forceFill(['pump_curve' => true])->save();
        $this->group = new Article;
        $this->group->forceFill(['code' => 'S4', 'name' => 'Bronpomp S4', 'unit' => 'st', 'vat_rate' => 21, 'category_id' => $category->id, 'is_group' => true, 'options' => [['name' => 'Type', 'values' => []]]])->save();
        $this->tables = [self::table([['S4 4/9', '62;56;49;-'], ['S4 4/14', '96;87;76;61'], ['S4 8/9', '54;-;52;50']])];
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiEnabled', true);
        $this->app->instance(SeriesVariantReader::class, new class($this) implements SeriesVariantReader
        {
            public function __construct(private readonly NewSubItemCurvesTest $test) {}

            public function readVariants(string $apiKey, string $model, array $files, array $articles, bool $withCurves = false): array
            {
                $this->test->readings++;
                $this->test->asked = $withCurves;
                if ($this->test->error !== null) {
                    throw $this->test->error;
                }

                $tables = $withCurves ? ['tables' => $this->test->tables] : [];

                return ['answer' => ['variants' => [], 'numbers' => [['number' => '60141234', 'name' => 'S4 4/14', 'article' => '', 'source' => 'b1', 'quote' => 'S4 4/14 60141234']], ...$tables], 'model' => $model];
            }
        });
    }

    /**
     * @param  list<array{string, string}|array{string, string, string}>  $pumps  name, heads and doubt
     * @param  array<string, string>  $extra
     * @return array<string, mixed>
     */
    private static function table(array $pumps, array $extra = []): array
    {
        return ['source' => 'b1', 'from' => 'tabel', 'flow_unit' => 'm3/h', 'head_unit' => 'm', 'flows' => '0;1.8;3;4.2',
            'pumps' => array_map(static fn (array $pump): array => ['name' => $pump[0], 'heads' => $pump[1], 'doubt' => $pump[2] ?? ''], $pumps), ...$extra];
    }

    private function addPdf(string $name = 'serie.pdf'): void
    {
        $content = "%PDF-1.4\n% {$name}\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $this->post("/api/articles/{$this->group->id}/documents", ['document' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json'])->assertCreated();
    }

    private function newSub(string $code, string $value): Article
    {
        $this->postJson("/api/articles/{$this->group->id}/sub-items", ['code' => $code, 'values' => ['Type' => $value]])->assertCreated();

        return Article::query()->where('code', $code)->sole();
    }

    /** @return list<list<float>> what the webshop gets */
    private function shopPoints(Article $article): array
    {
        return array_map(array_values(...), app(PumpCurves::class)->points([$article->id])[$article->id] ?? []);
    }

    private function note(Article $article): ?string
    {
        return PumpCurve::query()->where('article_id', $article->id)->first()?->note;
    }

    public function test_one_reading_fills_every_new_sub_article(): void
    {
        $this->addPdf();
        $small = $this->newSub('S4-9', '4/9 M KIT 230V');
        $this->assertSame([[0.0, 62.0], [1.8, 56.0], [3.0, 49.0]], $this->shopPoints($small));
        $this->assertTrue($this->asked);
        // An empty cell in the middle moves nothing.
        $this->assertSame([[0.0, 54.0], [3.0, 52.0], [4.2, 50.0]], $this->shopPoints($this->newSub('S4-89', '8/9')));
        $this->assertSame(1, $this->readings);

        // A copy is a new sub-article too, and a new PDF is read before it counts.
        $this->travel(1)->minutes();
        $this->addPdf('nieuw.pdf');
        $this->postJson("/api/articles/{$small->id}/copy", ['code' => 'S4-14', 'values' => ['Type' => '4/14']])->assertCreated();
        $this->assertSame(61.0, $this->shopPoints(Article::query()->where('code', 'S4-14')->sole())[3][1]);
        $this->assertSame(2, $this->readings);
    }

    /** No copy of the file: the shop and every reading use the PDFs of the main product at each variant. */
    public function test_the_pdfs_of_the_main_product_show_at_the_new_sub_article(): void
    {
        $this->addPdf();
        $sub = $this->newSub('S4-9', '4/9');
        $this->getJson("/api/articles/{$sub->id}/media")->assertOk()->assertJsonCount(0, 'documents')->assertJsonCount(1, 'group_documents')->assertJsonPath('group_documents.0.name', 'serie.pdf');
        $this->getJson("/api/articles/{$this->group->id}/media")->assertOk()->assertJsonCount(1, 'documents')->assertJsonCount(0, 'group_documents');
    }

    public function test_nothing_is_read_without_the_switch_or_a_pdf(): void
    {
        $this->newSub('S4-9', '4/9');
        $this->addPdf();
        Category::query()->whereKey($this->group->category_id)->update(['pump_curve' => false]);
        $this->newSub('S4-14', '4/14');
        $this->assertSame([0, 0], [$this->readings, PumpCurve::query()->count()]);
    }

    public function test_the_reading_waits_in_the_queue_and_keeps_what_was_typed(): void
    {
        $this->addPdf();
        Queue::fake();
        $first = $this->newSub('S4-9', '4/9');
        $second = $this->newSub('S4-14', '4/14');
        Queue::assertPushed(ReadSeriesCurvesJob::class, 1);
        $this->getJson("/api/articles/{$first->id}/pump-curves")->assertJsonPath('rows.0.pending', true)->assertJsonPath('rows.0.points', []);
        $typed = [['flow' => '0', 'head' => '60'], ['flow' => '2', 'head' => '50']];
        $this->putJson("/api/articles/{$first->id}/pump-curves", ['curves' => [$first->id => $typed]])->assertOk()->assertJsonPath('rows.0.pending', false);

        app()->call([new ReadSeriesCurvesJob($this->group->id), 'handle']);
        $this->assertSame([[0.0, 60.0], [2.0, 50.0]], $this->shopPoints($first));
        $this->assertCount(4, $this->shopPoints($second));
    }

    public function test_what_is_not_sure_gets_a_note_and_stays_out_of_the_shop_until_it_is_saved(): void
    {
        $this->addPdf();
        $this->tables = [self::table([['S4 4/9', '62;56;49;-', 'De rij is slecht leesbaar.'], ['S4 4/14', '96;87;76;61']])];
        $doubtful = $this->newSub('S4-9', '4/9');
        $unknown = $this->newSub('S4-27', '4/27');
        $this->assertSame([[], []], [$this->shopPoints($doubtful), $this->shopPoints($unknown)]);
        $this->assertStringContainsString('slecht leesbaar', (string) $this->note($doubtful));
        $this->assertStringContainsString('Niet duidelijk welke rij', (string) $this->note($unknown));

        $this->getJson("/api/articles/{$doubtful->id}/pump-curves")->assertOk()->assertJsonCount(3, 'rows.0.points')->assertJsonPath('rows.0.points.1.head', 56);
        $points = [['flow' => '0', 'head' => '62'], ['flow' => '1.8', 'head' => '56'], ['flow' => '3', 'head' => '49']];
        $this->putJson("/api/articles/{$doubtful->id}/pump-curves", ['curves' => [$doubtful->id => $points]])
            ->assertOk()->assertJsonPath('rows.0.note', '');
        $this->assertCount(3, $this->shopPoints($doubtful));
    }

    public function test_a_pdf_without_any_curve_gives_no_note(): void
    {
        $this->addPdf();
        $this->tables = [];
        $sub = $this->newSub('S4-9', '4/9');
        $this->getJson("/api/articles/{$sub->id}/pump-curves")->assertOk()->assertJsonPath('rows.0.pending', false)->assertJsonPath('rows.0.note', '');
        $this->assertSame([1, 0], [$this->readings, PumpCurve::query()->count()]);
    }

    #[TestWith(['unreachable'])]
    #[TestWith(['unreadable'])]
    public function test_a_reading_that_was_too_long_goes_without_the_curves_next_time(string $code): void
    {
        $this->addPdf();
        $this->error = new OrderDocumentFailed($code, 'De AI-dienst is niet bereikbaar. Probeer het later opnieuw.');
        $this->postJson("/api/articles/{$this->group->id}/documents/variants")->assertStatus(502);
        $this->assertTrue($this->asked);
        $this->error = null;
        $this->postJson("/api/articles/{$this->group->id}/documents/variants")->assertOk();
        $this->assertFalse($this->asked);
        // A new sub-article asks nothing then, because no curve would come.
        $this->asked = null;
        $this->assertStringContainsString('Uit PDF lezen', (string) $this->note($this->newSub('S4-9', '4/9')));
        $this->assertNull($this->asked);
        $this->travel(61)->minutes();
        $this->postJson("/api/articles/{$this->group->id}/documents/variants")->assertOk();
        $this->assertTrue($this->asked);
    }

    /** A list of new rows is handled once, not once per row. */
    public function test_many_new_rows_read_the_reading_once(): void
    {
        $this->addPdf();
        $this->newSub('S4-9', '4/9');
        $read = 0;
        DB::listen(static function (QueryExecuted $query) use (&$read): void {
            $read += str_starts_with($query->sql, 'select') && str_contains($query->sql, 'series_readings') ? 1 : 0;
        });
        $rows = array_map(static fn (int $index): array => ['number' => (string) (7000 + $index), 'code' => "S4-N{$index}", 'value' => "4/14 T {$index}00V"], range(1, 8));
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => $rows])->assertOk();
        $this->assertSame(9, PumpCurve::query()->where('note', '')->where('pending', false)->count());
        $this->assertSame(1, $read);
    }

    public function test_a_failed_reading_never_stops_the_new_sub_article(): void
    {
        $this->addPdf();
        $this->error = new OrderDocumentFailed('ai_failed', 'De AI-dienst reageert niet.', 502);
        $this->assertStringContainsString('De AI-dienst reageert niet.', (string) $this->note($this->newSub('S4-9', '4/9')));
        $this->error = new \RuntimeException('onverwacht');
        $second = $this->newSub('S4-14', '4/14');
        $this->assertStringContainsString('Uit PDF lezen', (string) $this->note($second));
        $this->getJson("/api/articles/{$second->id}/pump-curves")->assertJsonPath('rows.0.pending', false);

        // Without AI nobody expects a curve.
        app(Settings::class)->set('aiEnabled', false);
        $this->assertNull($this->note($this->newSub('S4-27', '4/27')));
        $this->assertSame(0, SeriesReading::query()->count());
    }

    public function test_the_manufacturer_number_points_at_the_row(): void
    {
        $this->addPdf();
        $this->tables = [self::table([['S4 4/9', '62;56;49;-'], ['S4 4/14', '96;87;76;61']])];
        // Both rows at once: one reading.
        $rows = [['number' => '060141234', 'code' => 'S4-X', 'value' => 'groot'], ['number' => '555', 'code' => 'S4-Y', 'value' => '4/9']];
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => $rows])->assertOk();
        $this->assertCount(4, $this->shopPoints(Article::query()->where('code', 'S4-X')->sole()));
        $this->assertCount(3, $this->shopPoints(Article::query()->where('code', 'S4-Y')->sole()));
        $this->assertSame(1, $this->readings);
    }

    public function test_only_a_row_that_is_surely_its_own_counts(): void
    {
        /**
         * @param  list<array<string, mixed>>  $tables
         */
        $of = static fn (array $tables, string $text, string ...$names): ?array => SeriesCurves::of($tables, ['b1' => 'serie.pdf'], array_values($names), [$text], 'Bronpomp S4');
        $table = self::table([['S4 4/9', '62;56;49;39'], ['S4 4/9 T', '64;58;51;41'], ['S4 14/9', '30;29;28;27']]);
        // Both 4/9 rows can be it, with other points.
        $this->assertNull($of([$table], 'Bronpomp 4/9 T 400V'));
        $this->assertSame(62.0, $of([$table], 'Bronpomp 4/9 M 230V')['points'][0]['head'] ?? null);
        $this->assertSame(64.0, $of([$table], 'Bronpomp', 's4 4/9 t')['points'][0]['head'] ?? null);
        $this->assertNull($of([$table], 'Bronpomp 4/90'));
        $this->assertNull($of([self::table([['2', '62;56;49;39'], ['3', '40;38;36;34']])], 'Bronpomp 2 kW'));
        // The same points for 230V and 400V are one answer.
        $this->assertNotNull($of([self::table([['4/9 M', '62;56;49;39'], ['4/9 T', '62;56;49;39']])], 'Pomp 4/9 M T'));
        // The numbers of a type stay together and in order: another pump of the series is not its own.
        $series = self::table([['CR 3-2', '20;18;14;9'], ['CR 3-5', '50;46;38;24'], ['CR 3-7', '70;64;52;33']]);
        $cr = static fn (string $text, string ...$names): ?array => SeriesCurves::of([$series], ['b1' => 'serie.pdf'], array_values($names), [$text], 'Pomp CR');
        foreach (['Pomp CR 5-3', 'Pomp CR 3-4 2 polig', 'Pomp CR 1-7 3 fase', 'Pomp CR 13-5', 'Pomp CR 1-3-5', 'Pomp CR 35'] as $other) {
            $this->assertNull($cr($other), $other);
        }
        $this->assertNull($cr('Pomp', 'CR 35'));
        foreach (['Pomp CR 3-5', 'CR3 - 3-5 230V', 'Pomp CR 3/5 2 polig'] as $same) {
            $this->assertSame(50.0, $cr($same)['points'][0]['head'] ?? null, $same);
        }
        $this->assertNull(SeriesCurves::of([self::table([['CR 1-3', '20;18;14;9']])], ['b1' => 'serie.pdf'], [], ['Pomp CR 1-3-5A'], 'Pomp CR'));
        // Words that all rows share still count when a row has no other ("BEST ONE").
        $best = self::table([['BEST ONE', '20;18;14;9'], ['BEST ONE VOX', '50;46;38;24']]);
        $named = static fn (string $text): mixed => SeriesCurves::of([$best], ['b1' => 'serie.pdf'], [], [$text], 'Pomp Best')['points'][0]['head'] ?? null;
        $this->assertSame(20.0, $named('Pomp Best One'));
        $this->assertNull($named('Pomp Best Two Vox'));
        $this->assertNotNull($of([self::table([['S4 - 8 / 9', '54;53;52;50'], ['S4 - 8 / 15', '90;88;86;84']])], 'Bronpomp S4 - 8/9 - 230V'));
        $spaced = [self::table([['CR 3 5', '50;46;38;24'], ['CR 3 7', '70;64;52;33']])];
        $this->assertNull($of($spaced, 'Pomp CR 1 3 5'));
        $this->assertNotNull($of($spaced, 'Pomp CR 3 5 230V'));
        // Not as many heads as flows, or an unknown file: the columns or the source are not sure.
        $this->assertNull($of([self::table([['S4 4/9', '62;56;49'], ['S4 4/14', '96;87;76;61']])], 'Bronpomp 4/9'));
        $this->assertNull($of([self::table([['S4 4/9', '62;56;49;39'], ['S4 4/14', '96;87;76;61']], ['source' => 'b9'])], 'Bronpomp 4/9'));
        // Another unit is converted by us, and points from a drawing have to be checked.
        $litres = $of([self::table([['S4 4/9', '62;56;49;39'], ['S4 4/14', '96;87;76;61']], ['flow_unit' => 'l/min', 'flows' => '0;30;50;70', 'from' => 'grafiek'])], 'Bronpomp 4/9');
        $this->assertNotNull($litres);
        $this->assertSame(1.8, $litres['points'][1]['flow'] ?? null);
        $this->assertStringContainsString('grafiek', $litres['doubt']);
    }

    public function test_the_curves_are_only_asked_for_pumps(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'model' => 'x', 'content' => [['type' => 'text', 'text' => '{"variants":[],"numbers":[],"tables":[]}']]])]);
        $file = ['key' => 'b1', 'kind' => 'pdf', 'name' => 'serie.pdf', 'article' => '', 'media_type' => 'application/pdf', 'base64' => 'eA=='];
        foreach ([true, false] as $withCurves) {
            app(AnthropicArticleSpecReader::class)->readVariants('sk-test', AiModels::LIGHT, [$file], [], $withCurves);
            Http::assertSent(static fn (Request $request): bool => str_contains($request->body(), '"tables"') === $withCurves && str_contains($request->body(), 'pompcurve') === $withCurves);
        }
    }
}
