<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\Conversion\CodeReading;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteLine;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Converting existing articles to speaking codes: what is read from a name, the proposals with their refusals, applying
 * with the old code kept as old number, and the rights and organisation limits.
 */
final class CodeConversionTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    public function test_diameter_and_thread_are_read_from_a_name(): void
    {
        $this->assertSame('20', CodeReading::diameter(CodeReading::normalize('Koppeling Ø20 mm')));
        $this->assertSame('32', CodeReading::diameter(CodeReading::normalize('PE-buis 32mm zwart')));
        $this->assertSame('', CodeReading::diameter('sproeier'));
        $this->assertSame('34', CodeReading::thread(CodeReading::normalize('Koppeling 20 mm ¾" binnendraad')));
        $this->assertSame('114', CodeReading::thread(CodeReading::normalize('Nippel G 1 1/4')));
        $this->assertSame('', CodeReading::thread('geen maat'));
    }

    public function test_routes_need_sign_in_and_the_right(): void
    {
        $this->getJson('/api/articles/code-conversion')->assertUnauthorized();
        $this->postJson('/api/articles/code-conversion', [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/code-conversion')->assertForbidden();
        $this->postJson('/api/articles/code-conversion', ['rows' => []])->assertForbidden();
    }

    public function test_proposals_mark_ready_unknown_and_double_codes(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $kind = $this->kind();
        $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'OUD-1', 'name' => 'Koppeling binnendraad 20 mm 3/4"'])));
        $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'OUD-2', 'name' => 'Koppeling binnendraad 20mm ¾ inch'])));
        $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'OUD-3', 'name' => 'Koppeling binnendraad zonder maat'])));
        $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'OUD-4', 'name' => 'Onbekend ding 25 mm'])));

        $response = $this->getJson('/api/articles/code-conversion')->assertOk()->assertJsonPath('open', 4)->assertJsonPath('converted', 0)->assertJsonPath('kinds.0.label', 'UD.KBI – Koppeling binnendraad');
        $items = $response->json('items');
        $this->assertIsArray($items);
        $byCode = [];
        foreach ($items as $item) {
            $this->assertIsArray($item);
            $code = $item['code'];
            $this->assertIsString($code);
            $byCode[$code] = $item;
        }
        $this->assertSame(['klaar', 'UD.KBI.20.34', $kind->id], [$byCode['OUD-1']['status'], $byCode['OUD-1']['new_code'], $byCode['OUD-1']['sub_group_id']]);
        $this->assertSame('dubbel', $byCode['OUD-2']['status']);
        $this->assertSame('geen_diameter', $byCode['OUD-3']['status']);
        $this->assertSame('geen_soort', $byCode['OUD-4']['status']);
    }

    public function test_a_series_continues_behind_the_given_code(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->kind();
        foreach (['OUD-1', 'OUD-2', 'OUD-3'] as $code) {
            $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => $code, 'name' => 'Koppeling binnendraad 20 mm 3/4"'])));
        }

        $response = $this->getJson('/api/articles/code-conversion?after=OUD-1')->assertOk()->assertJsonPath('open', 3)->assertJsonPath('next_after', null);
        $codes = array_map(static fn (mixed $item): mixed => is_array($item) ? $item['code'] : null, (array) $response->json('items'));
        $this->assertSame(['OUD-2', 'OUD-3'], $codes);
        $this->getJson('/api/articles/code-conversion?after='.str_repeat('x', 61))->assertUnprocessable();
    }

    public function test_apply_converts_keeps_the_old_code_and_refuses_the_rest(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $kind = $this->kind();
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'OUD-1', 'name' => 'Koppeling 20 mm'])));
        $second = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'OUD-2', 'name' => 'Koppeling 20 mm bis'])));
        $third = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'OUD-3', 'name' => 'Koppeling 25 mm'])));

        $result = $this->postJson('/api/articles/code-conversion', ['rows' => [
            ['id' => $first, 'sub_group_id' => $kind->id, 'diameter' => '20', 'thread' => '3/4"'],
            ['id' => $second, 'sub_group_id' => $kind->id, 'diameter' => '20', 'thread' => '34'],
            ['id' => $third, 'sub_group_id' => '', 'diameter' => '25', 'thread' => ''],
        ]])->assertOk()->assertJsonPath('converted', 1);
        $this->assertSame(['UD.KBI.20.34', true], [$result->json('results.0.code'), $result->json('results.0.ok')]);
        $this->assertSame('bezet', $result->json('results.1.status'));
        $this->assertSame('geen_soort', $result->json('results.2.status'));

        $article = Article::query()->findOrFail($first);
        $this->assertSame(['UD.KBI.20.34', $kind->id], [$article->code, $article->sub_group_id]);
        $this->assertNotNull($article->main_group_id);
        $this->assertSame('OUD-1', ArticleAlias::query()->where('article_id', $first)->value('alias'));
        $this->assertSame('OUD-2', Article::query()->findOrFail($second)->code);

        // Searching on the old number still finds the article; a second conversion of the same article is refused.
        $this->getJson('/api/articles?q=OUD-1')->assertOk()->assertJsonPath('data.0.id', $first);
        $this->postJson('/api/articles/code-conversion', ['rows' => [['id' => $first, 'sub_group_id' => $kind->id, 'diameter' => '25', 'thread' => '']]])
            ->assertOk()->assertJsonPath('converted', 0)->assertJsonPath('results.0.status', 'al_omgezet');
        $this->getJson('/api/articles/code-conversion')->assertOk()->assertJsonPath('converted', 1)->assertJsonPath('open', 2);
    }

    public function test_apply_validates_its_input_and_does_not_touch_another_organisation(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $kind = $this->kind();
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'OUD-1', 'name' => 'Koppeling 20 mm'])));
        $this->postJson('/api/articles/code-conversion', ['rows' => [['id' => 'geen-uuid']]])->assertUnprocessable();
        $this->postJson('/api/articles/code-conversion', [])->assertUnprocessable();

        DB::table((new Article)->getTable())->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/articles/code-conversion')->assertOk()->assertJsonPath('open', 0);
        $this->postJson('/api/articles/code-conversion', ['rows' => [['id' => $id, 'sub_group_id' => $kind->id, 'diameter' => '20', 'thread' => '']]])
            ->assertOk()->assertJsonPath('converted', 0)->assertJsonPath('results.0.status', 'fout');
    }

    public function test_the_new_code_follows_in_open_documents_only(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $kind = $this->kind();
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'OUD-1', 'name' => 'Koppeling 20 mm'])));
        foreach ([Quote::DRAFT, 'verzonden'] as $status) {
            $quote = new Quote;
            $quote->forceFill(['number' => 'OF-'.$status, 'status' => $status, 'title' => 'Tuin', 'customer' => ['name' => 'X'], 'customer_name' => 'X', 'vat_breakdown' => [], 'quote_date' => '2026-12-01', 'valid_until' => '2026-12-31'])->save();
            $line = new QuoteLine;
            $line->forceFill(['quote_id' => $quote->id, 'position' => 1, 'line_key' => 'a', 'section' => 'materiaal', 'article_id' => $id, 'code' => 'OUD-1', 'description' => 'Knie', 'quantity_hundredths' => 100, 'unit_price_cents' => 100, 'amount_cents' => 100, 'vat_rate' => 21])->save();
        }

        $this->postJson('/api/articles/code-conversion', ['rows' => [['id' => $id, 'sub_group_id' => $kind->id, 'diameter' => '20', 'thread' => '34']]])
            ->assertOk()->assertJsonPath('converted', 1);

        $this->assertSame(['OUD-1', 'UD.KBI.20.34'], QuoteLine::query()->orderBy('code')->pluck('code')->all());
    }
}
