<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\KeywordLists;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Keyword lists in the description for search engines move to Zoekwoorden (TAK-0039): the preview shows only lists,
 * applying moves them, a sentence is never touched, and the right voorraad is needed.
 */
final class KeywordListsTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->set('modules', ['webshop' => true]);
    }

    public function test_it_needs_the_right_voorraad(): void
    {
        $this->getJson('/api/webshop/keyword-lists')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/webshop/keyword-lists')->assertForbidden();
        $this->postJson('/api/webshop/keyword-lists', ['ids' => ['00000000-0000-4000-8000-000000000000']])->assertForbidden();
    }

    public function test_the_preview_lists_keyword_lists_and_no_sentences(): void
    {
        $list = $this->shopArticle('ATN.PF', 1000, [], ['seo_description' => 'Pressflow, drukschakelaar, afslag, presflo,']);
        $this->shopArticle('SENT-1', 1000, [], ['seo_description' => 'Een stevige pomp, geschikt voor tuin. Levering uit voorraad.']);
        $this->shopArticle('PLAIN-1', 1000, [], ['seo_description' => 'Een stevige pomp voor de tuin']);
        $this->shopArticle('NONE-1', 1000);
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/webshop/keyword-lists')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.article_id', $list->id)->assertJsonPath('items.0.code', 'ATN.PF')
            ->assertJsonPath('items.0.keywords_after', 'Pressflow, drukschakelaar, afslag, presflo');
    }

    public function test_applying_moves_the_list_keeps_existing_words_and_skips_what_is_no_list(): void
    {
        $moved = $this->shopArticle('ATN.PF', 1000, [], ['seo_description' => 'Pressflow, drukschakelaar, afslag', 'keywords' => 'afslag, pomp']);
        $sentence = $this->shopArticle('SENT-1', 1000, [], ['seo_description' => 'Mooi, sterk. Snel geleverd.']);
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->postJson('/api/webshop/keyword-lists', ['ids' => [$moved->id, $sentence->id, $moved->id]])->assertOk()->assertJsonPath('changed', 1);

        $row = DB::table('shop_article_terms')->where('article_id', $moved->id)->first(['keywords', 'seo_description']);
        $this->assertNotNull($row);
        $this->assertSame('afslag, pomp, Pressflow, drukschakelaar', $row->keywords);
        $this->assertNull($row->seo_description);
        $this->assertSame('Mooi, sterk. Snel geleverd.', DB::table('shop_article_terms')->where('article_id', $sentence->id)->value('seo_description'));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.keyword_lists_moved')->count());
        $this->postJson('/api/webshop/keyword-lists', ['ids' => [$moved->id]])->assertOk()->assertJsonPath('changed', 0);
        $this->postJson('/api/webshop/keyword-lists', ['ids' => []])->assertUnprocessable();
    }

    public function test_the_merge_never_goes_over_the_maximum_length(): void
    {
        $words = [];
        for ($i = 0; $i < 120; $i++) {
            $words[] = 'woord'.$i;
        }
        $merged = KeywordLists::merge(null, implode(', ', $words));
        $this->assertLessThanOrEqual(KeywordLists::MAX_LENGTH, mb_strlen($merged));
        $this->assertStringStartsWith('woord0, woord1', $merged);
        $this->assertStringEndsNotWith(',', $merged);
    }

    public function test_a_single_sentence_with_a_comma_is_no_list(): void
    {
        $this->assertTrue(KeywordLists::isKeywordList('Pressflow, drukschakelaar, afslag,'));
        $this->assertFalse(KeywordLists::isKeywordList('Stevige tuinpomp, geschikt voor kleine tuinen.'));
        $this->assertFalse(KeywordLists::isKeywordList('Stevige pomp, goed! Snel'));
    }

    public function test_applying_skips_an_article_when_words_would_be_lost(): void
    {
        $existing = [];
        for ($i = 0; $i < 44; $i++) {
            $existing[] = 'bestand'.$i;
        }
        $full = $this->shopArticle('FULL-1', 1000, [], ['seo_description' => 'nieuwwoord, '.str_repeat('x', 40), 'keywords' => implode(', ', $existing)]);
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->postJson('/api/webshop/keyword-lists', ['ids' => [$full->id]])->assertOk()->assertJsonPath('changed', 0);

        $this->assertSame('nieuwwoord, '.str_repeat('x', 40), DB::table('shop_article_terms')->where('article_id', $full->id)->value('seo_description'));
    }
}
