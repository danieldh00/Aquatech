<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\SpecDrafts;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * AI specifications wait as drafts until an admin accepts them (Melding: TAK-0311, S-04): accept moves them to the
 * specifications (what the shop shows), reject drops them, and the list, the catalogue and the detail show the count.
 */
final class SpecDraftsTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @param array<string, mixed> $extra */
    private function article(array $extra = []): Article
    {
        $article = new Article;
        $article->forceFill([...['code' => 'DRAFT.1', 'name' => 'Sproeier', 'unit' => 'st', 'vat_rate' => 21], ...$extra])->save();

        return $article;
    }

    /** @return list<array{name: string, value: string, source: string, quote: string}> */
    private function drafts(): array
    {
        return [
            ['name' => 'Werkdruk', 'value' => '6 bar', 'source' => 'https://a.example/p', 'quote' => 'Werkdruk 6 bar'],
            ['name' => 'Inlaat', 'value' => '3/4"', 'source' => 'https://a.example/p', 'quote' => 'Inlaat 3/4"'],
        ];
    }

    public function test_rights_and_unknown_article(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson("/api/articles/{$id}/specs/drafts", ['action' => 'accept'])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson("/api/articles/{$id}/specs/drafts", ['action' => 'accept'])->assertForbidden();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson("/api/articles/{$id}/specs/drafts", ['action' => 'accept'])->assertNotFound();
    }

    public function test_accepting_all_moves_the_drafts_to_the_specifications(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article(['specifications' => [['name' => 'Materiaal', 'value' => 'Messing']], 'specifications_draft' => $this->drafts()]);

        $this->postJson("/api/articles/{$article->id}/specs/drafts", ['action' => 'accept'])->assertOk()
            ->assertJsonPath('accepted', 2)->assertJsonPath('drafts', []);

        $saved = Article::query()->findOrFail($article->id);
        $this->assertSame([['name' => 'Materiaal', 'value' => 'Messing'], ['name' => 'Werkdruk', 'value' => '6 bar'], ['name' => 'Inlaat', 'value' => '3/4"']], $saved->specifications);
        $this->assertSame([], $saved->specifications_draft);
        $this->assertDatabaseHas('audit_log', ['event' => 'articles.spec_drafts_accepted']);
    }

    public function test_one_named_draft_can_be_accepted_or_rejected(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article(['specifications_draft' => $this->drafts()]);

        $this->postJson("/api/articles/{$article->id}/specs/drafts", ['action' => 'accept', 'names' => ['werkdruk']])->assertOk()->assertJsonPath('accepted', 1);
        $this->postJson("/api/articles/{$article->id}/specs/drafts", ['action' => 'reject', 'names' => ['Inlaat']])->assertOk()->assertJsonPath('rejected', 1);

        $saved = Article::query()->findOrFail($article->id);
        $this->assertSame([['name' => 'Werkdruk', 'value' => '6 bar']], $saved->specifications);
        $this->assertSame([], $saved->specifications_draft);
    }

    public function test_a_draft_whose_name_the_article_got_meanwhile_is_dropped_not_overwritten(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article(['specifications' => [['name' => 'Werkdruk', 'value' => '4 bar']], 'specifications_draft' => $this->drafts()]);

        $this->postJson("/api/articles/{$article->id}/specs/drafts", ['action' => 'accept'])->assertOk()
            ->assertJsonPath('accepted', 1)->assertJsonPath('rejected', 1);

        $this->assertSame([['name' => 'Werkdruk', 'value' => '4 bar'], ['name' => 'Inlaat', 'value' => '3/4"']], Article::query()->findOrFail($article->id)->specifications);
    }

    public function test_a_draft_stays_when_the_specification_list_is_full(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $own = array_map(static fn (int $n): array => ['name' => "Eigen {$n}", 'value' => 'x'], range(1, 50));
        $article = $this->article(['specifications' => $own, 'specifications_draft' => $this->drafts()]);

        $this->postJson("/api/articles/{$article->id}/specs/drafts", ['action' => 'accept'])->assertOk()
            ->assertJsonPath('accepted', 0)->assertJsonPath('rejected', 0)->assertJsonCount(2, 'drafts');
        $this->assertCount(2, Article::query()->findOrFail($article->id)->specifications_draft);
    }

    public function test_the_list_filter_the_count_and_the_catalogue_show_what_waits(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $waiting = $this->article(['specifications_draft' => $this->drafts()]);
        $this->article(['code' => 'DRAFT.2']);
        $this->article(['code' => 'DRAFT.3', 'specifications_draft' => [$this->drafts()[0]], 'archived_at' => now()]);

        $this->getJson('/api/articles?spec_drafts=1&status=alle')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/articles?spec_drafts=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $waiting->id)->assertJsonPath('data.0.spec_draft_count', 2);
        $this->getJson('/api/articles')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/articles/catalogue')->assertOk()
            ->assertJsonPath('kpis.spec_draft_articles', 1)->assertJsonPath('kpis.spec_draft_specs', 2);
        $this->getJson("/api/articles/{$waiting->id}")->assertOk()->assertJsonPath('specification_drafts.0.source', 'https://a.example/p');
    }

    public function test_the_shop_feed_never_carries_a_draft(): void
    {
        $article = $this->article(['specifications' => [['name' => 'Materiaal', 'value' => 'Messing']], 'specifications_draft' => $this->drafts()]);

        $this->assertSame([['name' => 'Materiaal', 'value' => 'Messing']], $article->specifications);
        $this->assertCount(3, SpecDrafts::taken($article));
    }

    public function test_the_action_is_required(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article();

        $this->postJson("/api/articles/{$article->id}/specs/drafts", [])->assertUnprocessable();
        $this->postJson("/api/articles/{$article->id}/specs/drafts", ['action' => 'delete'])->assertUnprocessable();
        // An empty selection is a mistake, not "all".
        $this->postJson("/api/articles/{$article->id}/specs/drafts", ['action' => 'accept', 'names' => []])->assertUnprocessable();
    }
}
