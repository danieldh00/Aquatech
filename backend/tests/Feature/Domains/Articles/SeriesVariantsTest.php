<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\CodeChange\CodeChange;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\SeriesVariants\MissingVariants;
use App\Domains\Articles\SeriesVariants\SeriesVariant;
use App\Domains\Articles\SeriesVariants\SeriesVariantReader;
use App\Domains\Articles\SeriesVariants\VariantTitle;
use App\Domains\Articles\Specs\AnthropicArticleSpecReader;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\ShopArticleTerms;
use App\Domains\Webshop\ShopPricer;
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
 * Variants of a series that stand in the PDF of a main product but not under it (Melding: TAK-0639): reported once, added
 * only after a click, and never in the webshop with the temporary code.
 */
final class SeriesVariantsTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @var list<array<string, string>> */
    public array $answer = [];

    /** @var list<array<string, string>> */
    public array $numbers = [];

    /** @var array{files: list<array<string, string>>, articles: list<array<string, string>>}|null */
    public ?array $asked = null;

    /** What happens while the AI is busy. */
    public ?\Closure $meanwhile = null;

    /** @param array<string, mixed> $extra */
    private function article(string $code, array $extra = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => "Bronpomp {$code}", 'unit' => 'stuk', 'vat_rate' => 21, 'stock_managed' => false, 'price_mode' => Article::PRICE_FIXED, ...$extra])->save();

        return $article;
    }

    /** A main product with the variants 4/9 and 8/15, and a PDF. */
    private function series(): Article
    {
        $group = $this->article('QS4', ['name' => 'Bronpomp QS4', 'is_group' => true, 'options' => [['name' => 'Type', 'values' => ['4/9', '8/15 T 400V']], ['name' => 'Kabel', 'values' => ['20 m']]]]);
        $this->article('QS4-9', ['group_id' => $group->id, 'sub_values' => ['Type' => '4/9', 'Kabel' => '20 m'], 'sub_sort' => 1]);
        $this->article('QS4-15', ['group_id' => $group->id, 'sub_values' => ['Type' => '8/15 T 400V', 'Kabel' => '20 m'], 'sub_sort' => 2]);

        return $group;
    }

    private function addPdf(Article $article, string $name = 'serie.pdf'): void
    {
        $content = "%PDF-1.4\n% {$name}\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $this->post("/api/articles/{$article->id}/documents", ['document' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json'])->assertCreated();
    }

    private function fakeReader(): void
    {
        app(Settings::class)->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        app(Settings::class)->set('aiEnabled', true);
        $test = $this;
        $this->app->instance(SeriesVariantReader::class, new class($test) implements SeriesVariantReader
        {
            public function __construct(private readonly SeriesVariantsTest $test) {}

            public function readVariants(string $apiKey, string $model, array $files, array $articles, bool $withCurves = false): array
            {
                $this->test->asked = ['files' => $files, 'articles' => $articles];
                ($this->test->meanwhile ?? static fn () => null)();

                return ['answer' => ['variants' => $this->test->answer, 'numbers' => $this->test->numbers], 'model' => $model];
            }
        });
    }

    /**
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    private static function named(string $name, array $extra = []): array
    {
        return ['name' => $name, 'source' => 'b1', 'quote' => "{$name} 0,75 1", 'like' => '', 'certainty' => 'zeker', 'reason' => '', ...$extra];
    }

    /**
     * What "Toevoegen" sends.
     *
     * @return array{name: string, title: string, value: string}
     */
    private static function checked(string $name, string $title = 'Bronpomp', ?string $value = null): array
    {
        return ['name' => $name, 'title' => $title, 'value' => $value ?? $name];
    }

    /**
     * @param  list<array<string, string>>  $variants
     * @param  array<int|string, string>  $existing  label => everything that names it
     * @param  list<string>  $unstocked
     * @return array<string, string> name => doubt
     */
    private static function missing(array $variants, array $existing, array $unstocked = [], string $series = 'Bronpomp S4'): array
    {
        $known = [];
        foreach ($existing as $label => $text) {
            $known['a'.(count($known) + 1)] = ['label' => (string) $label, 'text' => $text];
        }

        return array_column(MissingVariants::from(['variants' => $variants], ['b1' => 'serie.pdf'], $known, $unstocked, $series), 'doubt', 'name');
    }

    public function test_reading_also_gives_the_manufacturer_numbers_that_stand_in_the_pdf(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->series();
        $this->fakeReader();
        $url = "/api/articles/{$group->id}/documents/variants";
        $this->postJson($url)->assertOk()->assertJsonPath('pdf', false)->assertJsonPath('numbers', []);
        $this->addPdf($group);
        $number = static fn (string $number, string $name, string $article = '', string $quote = '4/9 6014 1234 8/15 60141235 8/9 60141236'): array => ['number' => $number, 'name' => $name, 'article' => $article, 'source' => 'b1', 'quote' => $quote];
        $this->numbers = [
            $number('6014 1234', '4/9', 'a1'), $number('60141235', '8/15', 'a2'), $number('60141236', '8/9'),
            // Invented, and one number at two variants.
            $number('999', '8/20'), $number('77', '4/9', 'a1', '77'), $number('077', '8/15', 'a2', '077'),
            // Written in another way for the same article, cut off, and too long to be stored.
            $number('60141234', 'S4 4/9', 'a1', '60141234'), $number('6014', '8/9', '', '8/9 60149999'), $number(str_repeat('1', 61), '8/9', '', str_repeat('1', 61)),
        ];
        $first = Article::query()->where('code', 'QS4-9')->value('id');
        $second = Article::query()->where('code', 'QS4-15')->value('id');

        $this->postJson($url)->assertOk()->assertJsonPath('pdf', true)->assertJsonPath('numbers', [
            ['number' => '6014 1234', 'name' => '4/9', 'article' => $first],
            ['number' => '60141235', 'name' => '8/15', 'article' => $second],
            ['number' => '60141236', 'name' => '8/9', 'article' => null],
        ]);
    }

    public function test_guest_rights_and_other_organisation(): void
    {
        $group = $this->series();
        $unstocked = SeriesVariant::query()->create(['group_id' => $group->id, 'name' => '8/9']);
        $path = "/api/articles/{$group->id}";
        $calls = [['POST', 'documents/variants'], ['POST', 'series-variants'], ['POST', 'unstocked-variants'], ['DELETE', "unstocked-variants/{$unstocked->id}"]];
        foreach ($calls as [$method, $part]) {
            $this->json($method, "{$path}/{$part}", ['name' => '8/9'])->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRights('artikelen.inzien')->create());
        foreach ($calls as [$method, $part]) {
            $this->json($method, "{$path}/{$part}", ['name' => '8/9'])->assertForbidden();
        }

        $this->actingAs(User::factory()->admin()->create());
        $loose = $this->article('LOS');
        $this->postJson("/api/articles/{$loose->id}/series-variants", self::checked('8/9'))->assertUnprocessable();
        $this->postJson("{$path}/series-variants", self::checked(' - '))->assertUnprocessable();
        $this->postJson("{$path}/unstocked-variants", ['name' => str_repeat('a', 121)])->assertUnprocessable();
        // A decision of another main product is not found here.
        $this->deleteJson("/api/articles/{$loose->id}/unstocked-variants/{$unstocked->id}")->assertNotFound();
        $this->deleteJson("{$path}/unstocked-variants/".Str::uuid()->toString())->assertNotFound();

        DB::table('articles')->where('id', $group->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        foreach ($calls as [$method, $part]) {
            $this->json($method, "{$path}/{$part}", ['name' => '8/9'])->assertNotFound();
        }
    }

    public function test_only_what_is_really_missing_is_reported(): void
    {
        $existing = ['4/9' => 'QS4-9 Bronpomp S4 4/9 4/9 M KIT 230V', '8/15 T 400V' => 'QS4-15 Bronpomp 8/15 T 400V', 'DW 0,37' => 'DW037 DW 0,37'];
        $this->assertSame(['S4 8/9' => '', 'S4 1/22' => ''], self::missing([self::named('S4 4/9'), self::named('S4 8/9'), self::named('S4 1/22')], $existing));
        // Another spelling of what exists is not reported.
        $this->assertSame([], self::missing([self::named('S4 - 4 / 9 KIT'), self::named('4/9 m kit 230v'), self::named('DW 0.37', ['quote' => 'DW 0.37'])], $existing));
        // What only looks like an existing one is reported to look at.
        $this->assertSame(['S4 8/15 KIT' => 'Lijkt op "8/15 T 400V".', 'S4 8-15' => 'Lijkt op "8/15 T 400V".'], self::missing([self::named('S4 8/15 KIT'), self::named('S4 8-15')], $existing));
        $this->assertSame(['S4 9/1' => 'Lijkt op "4/9".'], self::missing([self::named('S4 9/1', ['like' => 'a1'])], $existing));
        $this->assertSame(['S4 9/1' => 'Staat onder een andere kop.'], self::missing([self::named('S4 9/1', ['certainty' => 'twijfel', 'reason' => 'Staat onder een andere kop.'])], $existing));
    }

    public function test_a_shared_voltage_or_one_loose_number_proves_nothing(): void
    {
        // "230V" stands in every new name, and is just the difference with the variant that exists.
        $this->assertSame(['4/9 230V' => 'Lijkt op "4/9 400V".', '8/9 230V' => ''], self::missing([self::named('4/9 230V'), self::named('8/9 230V')], ['4/9 400V' => 'S4 4/9 400V', '1/5 230V' => 'S4 1/5 230V']));
        // The same voltage does not make two types look alike.
        $this->assertSame(['8/9 400V' => ''], self::missing([self::named('8/9 400V')], ['4/9 400V' => 'S4 4/9 400V']));
        $this->assertSame(['2' => 'Lijkt op "1".'], self::missing([self::named('2')], ['1' => 'Model 1 2 polig']));
    }

    public function test_the_series_code_falls_away_but_a_type_number_never_does(): void
    {
        // One variant was added with "S4" in its name; the others stay known without it.
        $this->assertSame(['S4 1/22' => ''], self::missing([self::named('S4 4/9'), self::named('S4 2/13'), self::named('S4 1/22')], ['4/9' => 'P1 4/9 KIT', 'S4 2/13' => 'P2 S4 2/13'], series: 'Bronpomp'));
        // "KIT" is just the difference with the variant that exists.
        $this->assertSame(['4/9 KIT' => 'Lijkt op "4/9".', '8/9 KIT' => ''], self::missing([self::named('4/9 KIT'), self::named('8/9 KIT')], ['4/9' => 'P1 4/9', '4/14 KIT' => 'P2 4/14 KIT']));
        $this->assertSame(['4/9 KIT' => '', '4/9 M' => ''], self::missing([self::named('4/9 KIT'), self::named('4/9 M')], ['8/15' => 'P1 8/15 M KIT'], series: 'Bronpomp 4/9'));
    }

    public function test_a_name_has_to_stand_in_a_file_and_counts_once(): void
    {
        $this->assertSame(['S4 8/9' => ''], self::missing([
            self::named('S4 8/9'), self::named('S4  8/9'), self::named('8/9'),
            self::named('S4 8/12', ['quote' => 'S4 8/11 en 8/14']), self::named('S4 8/20', ['source' => 'b7']), self::named('S4 8/21', ['quote' => '']), self::named(''),
        ], []));
        $this->assertSame(['S4 8/9' => ''], self::missing([self::named('S4 8/9'), self::named('S4 1/22')], [], ['s4 1/22']));
        $this->assertSame([], MissingVariants::from(['variants' => 'geen'], [], [], [], ''));
    }

    public function test_the_whole_way_from_reading_to_the_webshop(): void
    {
        $this->fakeReader();
        app(Settings::class)->set('modules', ['webshop' => true]);
        $this->actingAs(User::factory()->admin()->create());
        $group = $this->series();
        $path = "/api/articles/{$group->id}";

        // Without a PDF of the main product there is nothing to compare, and no AI request.
        $this->postJson("{$path}/documents/variants")->assertOk()->assertExactJson(['pdf' => false, 'all_read' => true, 'missing' => [], 'unstocked' => [], 'numbers' => []]);
        $this->assertNull($this->asked);

        $this->addPdf($group);
        $this->answer = [self::named('QS4 4/9'), self::named('QS4 8/9'), self::named('QS4 1/22'), self::named('QS4 8/15 KIT', ['like' => 'a2'])];
        $read = $this->postJson("{$path}/documents/variants")->assertOk();
        $this->assertSame([['QS4 8/9', ''], ['QS4 1/22', ''], ['QS4 8/15 KIT', 'Lijkt op "8/15 T 400V 20 m".']], array_map(static fn (mixed $row): array => is_array($row) ? [$row['name'], $row['doubt']] : [], (array) $read->json('missing')));
        $this->assertSame(['a1', 'a2'], array_column($this->asked['articles'] ?? [], 'key'));
        $this->assertSame(1, Article::query()->where('is_group', true)->count());
        $this->assertSame(2, Article::query()->where('group_id', $group->id)->count());

        // An archived variant is in the system, so it is not missing.
        $archived = $this->article('QS4-89-OUD', ['group_id' => $group->id, 'sub_values' => ['Type' => '8/9'], 'archived_at' => now()]);
        $this->assertNotContains('QS4 8/9', array_column((array) $this->postJson("{$path}/documents/variants")->json('missing'), 'name'));
        $archived->delete();

        // Niet voeren: not reported on the next reading, also when clicked twice; Toch voeren brings it back.
        $stored = $this->postJson("{$path}/unstocked-variants", ['name' => 'QS4 1/22'])->assertCreated()->json('id');
        $this->assertIsString($stored);
        $this->assertSame($stored, $this->postJson("{$path}/unstocked-variants", ['name' => 'qs4 1/22'])->assertCreated()->json('id'));
        $again = $this->postJson("{$path}/documents/variants")->assertOk();
        $this->assertSame(['QS4 8/9', 'QS4 8/15 KIT'], array_column((array) $again->json('missing'), 'name'));
        $this->assertSame(['QS4 1/22'], array_column((array) $again->json('unstocked'), 'name'));
        $this->deleteJson("{$path}/unstocked-variants/{$stored}")->assertNoContent();
        $this->assertCount(3, (array) $this->postJson("{$path}/documents/variants")->json('missing'));

        // Toevoegen: a variant with a temporary code, without a price, and only the first option filled in.
        $row = $this->postJson("{$path}/series-variants", self::checked('QS4 8/9', 'Bronpomp QS4 8/9'))->assertCreated()->assertJson(['row' => ['code' => 'NIEUW-QS4-8-9', 'name' => 'Bronpomp QS4 8/9', 'label' => 'QS4 8/9', 'new' => true]])->json('row');
        $this->assertIsArray($row);
        $new = Article::query()->whereKey($row['id'])->firstOrFail();
        $this->assertSame([$group->id, null, ['Type' => 'QS4 8/9'], null], [$new->group_id, $new->sale_price_cents, $new->sub_values, $new->cost_price_cents]);
        $this->assertSame(['4/9', '8/15 T 400V', 'QS4 8/9'], $group->refresh()->options[0]['values']);
        $this->postJson("{$path}/series-variants", self::checked('qs4 8/9', value: 'iets anders'))->assertUnprocessable()->assertJsonValidationErrors(['name' => 'Deze variant is al toegevoegd.']);
        $this->assertNotContains('QS4 8/9', array_column((array) $this->postJson("{$path}/documents/variants")->json('missing'), 'name'));

        // Not in the webshop with the temporary code, also not with a price.
        $new->forceFill(['sale_price_cents' => 10000])->save();
        $terms = ['published' => true, 'promo' => null, 'pack_size' => 1, 'min_qty' => 1, 'price_tiers' => []];
        $this->putJson("/api/webshop/articles/{$new->id}/terms", $terms)->assertUnprocessable()->assertJsonValidationErrors('published');
        $this->putJson("/api/webshop/articles/{$new->id}/terms", [...$terms, 'published' => false])->assertOk();
        ShopArticleTerms::query()->where('article_id', $new->id)->update(['published' => true]);
        $this->assertSame([], $this->inShop($new));

        // With its own code it is an ordinary variant; the temporary code is no old number.
        app(CodeChange::class)->change($new, 'QS4-89', null);
        $this->assertSame([$new->id], $this->inShop($new->refresh()));
        $this->assertSame(0, ArticleAlias::query()->where('article_id', $new->id)->count());
        $this->putJson("/api/webshop/articles/{$new->id}/terms", $terms)->assertOk();
        $this->assertNotContains(true, array_column((array) $this->getJson("{$path}/specs")->json('rows'), 'new'));
    }

    /** @return list<string> ids that the webshop shows */
    private function inShop(Article $article): array
    {
        /** @var list<array{id: string, code: string}> $rows */
        $rows = [['id' => $article->id, 'code' => $article->code]];

        // @phpstan-ignore argument.type (only the id and the code count here)
        return array_map(static fn (array $row): string => $row['article']['id'], app(ShopPricer::class)->published($rows));
    }

    public function test_what_is_added_or_not_stocked_during_the_comparison_is_not_missing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->fakeReader();
        $group = $this->series();
        $this->addPdf($group);
        $this->answer = [self::named('S4 8/9'), self::named('S4 4/14'), self::named('S4 1/22')];
        $this->meanwhile = function () use ($group): void {
            $this->postJson("/api/articles/{$group->id}/series-variants", self::checked('S4 8/9'))->assertSuccessful();
            $this->postJson("/api/articles/{$group->id}/unstocked-variants", ['name' => 'S4 4/14'])->assertSuccessful();
        };

        $this->postJson("/api/articles/{$group->id}/documents/variants")->assertOk()
            ->assertJsonPath('missing.*.name', ['S4 1/22'])->assertJsonPath('unstocked.*.name', ['S4 4/14']);
    }

    public function test_the_last_found_list_is_still_there_without_a_new_request(): void
    {
        $this->getJson('/api/articles/'.Str::uuid7().'/documents/variants')->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->create());
        $this->fakeReader();
        $group = $this->series();
        $path = "/api/articles/{$group->id}";
        $this->getJson("{$path}/documents/variants")->assertOk()->assertExactJson(['variants' => null]);
        $this->addPdf($group);
        $this->travel(1)->minutes();
        $this->answer = [self::named('S4 8/9'), self::named('S4 4/14'), self::named('S4 1/22')];
        $this->numbers = [['number' => '60141234', 'name' => 'S4 4/9', 'article' => 'a1', 'source' => 'b1', 'quote' => 'S4 4/9 60141234'], ['number' => '60141235', 'name' => 'S4 8/9', 'article' => '', 'source' => 'b1', 'quote' => 'S4 8/9 60141235']];
        $read = $this->postJson("{$path}/documents/variants")->assertOk()->assertJsonPath('all_read', true)->assertJsonCount(2, 'numbers')->assertJsonPath('numbers.1.article', null)->json();
        $this->asked = null;

        // Opened again: the same answer.
        $this->getJson("{$path}/documents/variants")->assertOk()->assertExactJson(['variants' => $read]);

        // Added, also when it gets another name afterwards, and "Niet voeren": out of the list. "Toch voeren": back in it.
        $id = $this->postJson("{$path}/series-variants", self::checked('S4 8/9'))->assertCreated()->json('row.id');
        Article::query()->whereKey($id)->update(['name' => 'Andere naam', 'code' => 'EIGEN', 'sub_values' => json_encode(['Type' => 'Klein'])]);
        $stored = $this->postJson("{$path}/unstocked-variants", ['name' => 'S4 4/14'])->assertCreated()->json('id');
        $this->getJson("{$path}/documents/variants")->assertJsonPath('variants.missing.*.name', ['S4 1/22'])->assertJsonPath('variants.unstocked.*.name', ['S4 4/14'])->assertJsonPath('variants.numbers.1.article', $id);
        $this->assertIsString($stored);
        $this->deleteJson("{$path}/unstocked-variants/{$stored}")->assertNoContent();
        $this->getJson("{$path}/documents/variants")->assertJsonPath('variants.missing.*.name', ['S4 4/14', 'S4 1/22'])->assertJsonPath('variants.missing.0.source', 'serie.pdf');

        // A variant that is gone is no longer the one of its number.
        Article::query()->where('code', 'QS4-9')->delete();
        $this->getJson("{$path}/documents/variants")->assertJsonPath('variants.numbers.0.article', null);

        // A PDF that came later was not read; without the PDF of the list there is no list.
        $this->travel(1)->minutes();
        $this->addPdf($group, 'nieuwer.pdf');
        $this->getJson("{$path}/documents/variants")->assertJsonPath('variants.all_read', false);
        $this->assertNull($this->asked, 'No AI request.');
        $this->answer = [self::named('S4 1/22')];
        $this->postJson("{$path}/documents/variants")->assertOk();
        $this->getJson("{$path}/documents/variants")->assertJsonPath('variants.all_read', true)->assertJsonPath('variants.missing.*.name', ['S4 1/22']);
        // Another PDF with the same name is not the one that was read.
        ArticleDocument::query()->where('article_id', $group->id)->where('name', 'serie.pdf')->delete();
        ArticleDocument::query()->where('article_id', $group->id)->update(['name' => 'serie.pdf']);
        $this->getJson("{$path}/documents/variants")->assertJsonPath('variants.missing', []);
        ArticleDocument::query()->where('article_id', $group->id)->delete();
        $this->getJson("{$path}/documents/variants")->assertExactJson(['variants' => null]);

        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreign = $this->article('ANDERS', ['tenant_id' => $other->id, 'is_group' => true]);
        $this->getJson("/api/articles/{$foreign->id}/documents/variants")->assertNotFound();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson("{$path}/documents/variants")->assertForbidden();
    }

    public function test_a_value_with_other_capitals_is_not_added_to_the_options_twice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $group = $this->series();
        $group->forceFill(['options' => [['name' => 'Type', 'values' => ['4/9', '8/9 kit']]]])->save();

        $this->postJson("/api/articles/{$group->id}/series-variants", self::checked('8/9 KIT'))->assertSuccessful();

        $this->assertSame(['4/9', '8/9 kit'], $group->refresh()->options[0]['values'] ?? null);
        $this->assertSame(['Type' => '8/9 kit'], Article::query()->where('code', 'NIEUW-8-9-KIT')->sole()->sub_values);
    }

    public function test_the_proposed_name_follows_the_others_and_marks_what_the_pdf_does_not_tell(): void
    {
        $names = ['DAB S4 8/9 M KIT 230V | 1,5 kW- 2 pk bronpomp', 'DAB S4 4/9 M KIT 230V | 0,75 kW- 1 pk bronpomp'];
        $title = static fn (string $proposal, string $evidence): string => VariantTitle::from($proposal, 'S4 2/10', $evidence, $names, 200);
        $both = 'S4 2/10 1 x 230 V 0.55 0.75';

        $this->assertSame('DAB S4 2/10 M KIT 230V | 0,55 kW- 0,75 pk bronpomp', $title('DAB S4 2/10 M KIT 230V | 0.55 kW- 0,75 pk bronpomp', $both));
        $this->assertSame('DAB S4 2/10 [M of T?] KIT [230V of 400V?] | 0,55 kW- 0,75 pk bronpomp', $title('DAB S4 2/10 [M of T?] KIT [230V of 400V?] | 0,55 kW- 0,75 pk bronpomp', $both));
        // Every example has 230V, but the PDF does not say it here. The 2 of "2/10" is no power.
        $this->assertSame('DAB S4 2/10 M KIT [230V?] | 0,55 kW- [2?] pk bronpomp', $title('DAB S4 2/10 M KIT 230V | 0,55 kW- 2 pk bronpomp', 'S4 2/10 0,55'));
        $this->assertSame('DAB S4 KIT | [?] kW- [?] pk bronpomp 2/10', $title('DAB S4 KIT | kW- pk bronpomp 2/10', $both));
        $this->assertSame('DAB S4 2/10 M KIT 230V | [?] kW- 0,75 pk bronpomp', $title('DAB S4 2/10 M KIT 230V | kW- 0,75 pk bronpomp', $both));
        $this->assertSame('2/10 M [230V?] 0,55 [1?]', VariantTitle::from('2/10 M 230V 0,55 1', 'S4 2/10', 'S4 2/10 0,55', ['8/9 M 230V 1,5 2'], 200));
        $this->assertSame('DAB S4 2/10 [M?] KIT [230V?]', $title('DAB S4 2/10 [M] KIT [230V]', $both), 'Brackets without a question mark.');
        $this->assertSame('', VariantTitle::from(str_repeat('a', 201), 'S4 2/10', '', $names, 200));
    }

    public function test_a_variant_is_saved_with_the_name_and_option_value_that_were_checked(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->fakeReader();
        $group = $this->series();
        $path = "/api/articles/{$group->id}";
        $this->addPdf($group);
        $this->answer = [self::named('QS4 8/9', ['title' => 'Bronpomp QS4-9 8/9 400V', 'value' => '8/9 T 400V', 'evidence' => '8/9 3 x 400 V']), self::named('QS4 1/22')];
        $this->postJson("{$path}/documents/variants")->assertOk()
            ->assertJsonPath('missing.0.title', 'Bronpomp [QS4-9?] 8/9 400V')->assertJsonPath('missing.0.value', '8/9 T 400V')
            // An answer without a proposal, such as one from before, leaves it to the user.
            ->assertJsonPath('missing.1.title', '')->assertJsonPath('missing.1.value', '');
        $this->assertStringContainsString('"optiewaarde":"4/9"', $this->asked['articles'][0]['text'] ?? '');
        // The first option, also when the database puts the other one in front.
        $group->forceFill(['options' => [['name' => 'Uitvoering', 'values' => ['4/9']], ['name' => 'Type', 'values' => ['20 m']]]])->save();
        Article::query()->where('group_id', $group->id)->where('code', 'QS4-9')->update(['sub_values' => json_encode(['Uitvoering' => '4/9', 'Type' => '20 m'])]);
        $this->postJson("{$path}/documents/variants")->assertOk();
        $this->assertStringContainsString('"optiewaarde":"4/9"', $this->asked['articles'][0]['text'] ?? '');
        Article::query()->where('group_id', $group->id)->where('code', 'QS4-9')->update(['sub_values' => json_encode(['Type' => '4/9', 'Kabel' => '20 m'])]);
        $group->forceFill(['options' => [['name' => 'Type', 'values' => ['4/9', '8/15 T 400V']], ['name' => 'Kabel', 'values' => ['20 m']]]])->save();

        foreach (['title' => 'Bronpomp 8/9 [230V of 400V?]', 'value' => '8/9 [?]'] as $field => $text) {
            $this->postJson("{$path}/series-variants", [...self::checked('QS4 8/9'), $field => $text])->assertUnprocessable()->assertJsonValidationErrors([$field => 'Vul eerst in wat tussen [ ] staat.']);
            $this->postJson("{$path}/series-variants", [...self::checked('QS4 8/9'), $field => ' '])->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->postJson("{$path}/series-variants", [...self::checked('QS4 8/9'), $field => str_repeat('a', 201)])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson("{$path}/series-variants", self::checked('QS4 8/9', value: '8/15 t 400v'))->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->assertSame(2, Article::query()->where('group_id', $group->id)->count());

        $this->postJson("{$path}/series-variants", self::checked('QS4 8/9', 'Bronpomp QS4 8/9 400V', '8/9 T 400V'))->assertCreated();
        $new = Article::query()->where('code', 'NIEUW-QS4-8-9')->sole();
        $this->assertSame(['Bronpomp QS4 8/9 400V', ['Type' => '8/9 T 400V']], [$new->name, $new->sub_values]);
        $this->getJson("{$path}/documents/variants")->assertJsonPath('variants.missing.*.name', ['QS4 1/22']);

        // Without sub-articles there is no example: the name of the main product with the type.
        Article::query()->where('group_id', $group->id)->delete();
        $this->getJson("{$path}/documents/variants")->assertJsonPath('variants.missing.0.title', 'Bronpomp QS4 8/9')->assertJsonPath('variants.missing.0.value', 'QS4 8/9');
    }

    public function test_the_request_names_the_variants_that_exist(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'model' => 'x', 'content' => [['type' => 'text', 'text' => '{"variants":[]}']]])]);
        $read = app(AnthropicArticleSpecReader::class)->readVariants('sk-test', AiModels::LIGHT, [['key' => 'b1', 'kind' => 'pdf', 'name' => 'serie.pdf', 'article' => '', 'media_type' => 'application/pdf', 'base64' => 'eA==']], [['key' => 'a1', 'text' => 'Pomp 4/9']]);
        $this->assertSame(['variants' => []], $read['answer']);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->body(), 'Pomp 4') && str_contains($request->body(), '"like"') && str_contains($request->body(), 'Verzin of bereken geen typen') && str_contains($request->body(), '[230V of 400V?]'));
    }

    /** Every address that waits for the AI service gets longer than the 120 s of the HTTP client; the rest of /api/ stops at 60 s. */
    public function test_the_web_server_waits_for_every_reading(): void
    {
        $config = (string) file_get_contents(base_path('../ops/docker/web/nginx.conf'));
        $this->assertSame(1, preg_match('/location ~ (\^\S+) \{\s+include \S+;\s+fastcgi_read_timeout 130s;/', $config, $found));
        foreach (['articles.documents.specs', 'articles.documents.variants', 'articles.documents.pump-curves', 'articles.specs.lookup'] as $route) {
            $path = route($route, ['article' => '01a2ccb0-3877-7a20-9d69-59a2e5ac6034'], false);
            $this->assertMatchesRegularExpression('#'.($found[1] ?? '').'#', $path);
        }
    }
}
