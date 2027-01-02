<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** One supplier for many articles at once in "Bulk bewerken" (Melding: TAK-0673). */
final class BulkSupplierTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private const string ROUTE = '/api/articles/bulk-supplier';

    /** @param array<string, mixed> $values */
    private function article(string $code, array $values = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'st', ...$values])->save();

        return $article;
    }

    /** @param array<string, mixed> $values */
    private function link(Article $article, Supplier $supplier, bool $preferred, array $values = []): void
    {
        (new ArticleSupplier)->forceFill(['article_id' => $article->id, 'supplier_id' => $supplier->id, 'preferred' => $preferred, 'order_qty' => 1, ...$values])->save();
    }

    /** @return array<string, bool> supplier id to preferred */
    private function links(Article $article): array
    {
        $links = [];
        foreach (ArticleSupplier::query()->where('article_id', $article->id)->get() as $link) {
            $links[$link->supplier_id] = $link->preferred;
        }
        ksort($links);

        return $links;
    }

    /**
     * @param  array<string, bool>  $expected
     */
    private function assertLinks(array $expected, Article $article): void
    {
        ksort($expected);
        $this->assertSame($expected, $this->links($article), $article->code);
    }

    public function test_guest_401_and_without_the_rights_403(): void
    {
        $this->postJson(self::ROUTE, [])->assertUnauthorized();
        // Who delivers an article stays with the administrator, as at the article itself.
        $this->actingAs(User::factory()->staff()->create());
        $this->postJson(self::ROUTE, [])->assertForbidden();
    }

    public function test_an_unknown_or_archived_supplier_and_a_wrong_mode_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $archived = $this->supplier('Oud');
        $archived->forceFill(['archived_at' => now()])->save();
        $ids = [$this->article('A-1')->id];

        $this->postJson(self::ROUTE, ['ids' => $ids, 'supplier_id' => (string) Str::uuid7(), 'mode' => 'add'])->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $this->postJson(self::ROUTE, ['ids' => $ids, 'supplier_id' => $archived->id, 'mode' => 'add'])->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $this->postJson(self::ROUTE, ['ids' => $ids, 'supplier_id' => $this->supplier('Nieuw')->id, 'mode' => 'wis'])->assertUnprocessable()->assertJsonValidationErrors('mode');
        $this->assertSame(0, ArticleSupplier::query()->count());
    }

    public function test_adding_keeps_every_link_and_its_values_and_the_check_writes_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $chosen = $this->supplier('Unidelta');
        $other = $this->supplier('Bosta');
        $empty = $this->article('A-1');
        $filled = $this->article('A-2');
        $there = $this->article('A-3');
        $this->link($filled, $other, true, ['supplier_sku' => 'B-77', 'cost_price_cents' => 1234]);
        $this->link($there, $other, true);
        $this->link($there, $chosen, false, ['supplier_sku' => 'U-1']);
        $body = ['ids' => [$empty->id, $filled->id, $there->id], 'supplier_id' => $chosen->id, 'mode' => 'add'];

        $this->postJson(self::ROUTE, [...$body, 'preview' => true])->assertOk()
            ->assertJsonPath('changing', 2)->assertJsonPath('unchanged', 1)
            ->assertJsonPath('rows.0.before', [])->assertJsonPath('rows.0.after', [['name' => 'Unidelta', 'preferred' => true]])
            ->assertJsonPath('rows.1.before', [['name' => 'Bosta', 'preferred' => true]])
            ->assertJsonPath('rows.1.after', [['name' => 'Bosta', 'preferred' => true], ['name' => 'Unidelta', 'preferred' => false]]);
        $this->assertSame(3, ArticleSupplier::query()->count());

        $this->postJson(self::ROUTE, $body)->assertOk()->assertJsonPath('done', 2);
        $this->assertLinks([$chosen->id => true], $empty);
        $this->assertLinks([$other->id => true, $chosen->id => false], $filled);
        $this->assertLinks([$other->id => true, $chosen->id => false], $there);
        $kept = ArticleSupplier::query()->where('article_id', $filled->id)->where('supplier_id', $other->id)->firstOrFail();
        $this->assertSame(['B-77', 1234], [$kept->supplier_sku, $kept->cost_price_cents]);
        $this->assertSame('U-1', ArticleSupplier::query()->where('article_id', $there->id)->where('supplier_id', $chosen->id)->value('supplier_sku'));
        // The same request again, for example after a lost answer.
        $this->postJson(self::ROUTE, $body)->assertOk()->assertJsonPath('done', 0);
    }

    public function test_replacing_takes_the_place_of_the_preferred_supplier_only(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $chosen = $this->supplier('Unidelta');
        $old = $this->supplier('Bosta');
        $backup = $this->supplier('Reserve');
        $plain = $this->article('A-1');
        $asBackup = $this->article('A-2');
        $empty = $this->article('A-3');
        $already = $this->article('A-4');
        $this->link($plain, $old, true);
        $this->link($plain, $backup, false, ['supplier_sku' => 'R-1']);
        $this->link($asBackup, $old, true);
        $this->link($asBackup, $chosen, false, ['supplier_sku' => 'U-9', 'cost_price_cents' => 500]);
        $this->link($already, $chosen, true);

        $this->postJson(self::ROUTE, ['ids' => [$plain->id, $asBackup->id, $empty->id, $already->id], 'supplier_id' => $chosen->id, 'mode' => 'replace'])->assertOk()->assertJsonPath('done', 3);
        $this->assertLinks([$chosen->id => true, $backup->id => false], $plain);
        $this->assertLinks([$chosen->id => true], $asBackup);
        $this->assertLinks([$chosen->id => true], $empty);
        $this->assertLinks([$chosen->id => true], $already);
        $link = ArticleSupplier::query()->where('article_id', $asBackup->id)->firstOrFail();
        $this->assertSame(['U-9', 500], [$link->supplier_sku, $link->cost_price_cents]);
    }

    public function test_a_group_stands_for_its_active_sub_articles(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $chosen = $this->supplier('Unidelta');
        $group = $this->article('GRP', ['is_group' => true]);
        $one = $this->article('GRP-1', ['group_id' => $group->id]);
        $two = $this->article('GRP-2', ['group_id' => $group->id]);
        $gone = $this->article('GRP-3', ['group_id' => $group->id, 'archived_at' => now()]);

        // The sub-article that is chosen itself too counts once.
        $this->postJson(self::ROUTE, ['ids' => [$group->id, $one->id], 'supplier_id' => $chosen->id, 'mode' => 'add'])->assertOk()->assertJsonPath('done', 2);
        $this->assertLinks([$chosen->id => true], $one);
        $this->assertLinks([$chosen->id => true], $two);
        $this->assertLinks([], $gone);
        $this->assertLinks([], $group);
    }

    public function test_the_check_shows_the_price_of_the_new_factor_and_the_sale_price_stays(): void
    {
        $chosen = $this->supplier('Unidelta', '3.0000');
        $old = $this->supplier('Bosta', '2.0000');
        $article = $this->article('A-1', ['price_mode' => Article::PRICE_FACTOR, 'cost_price_cents' => 1000, 'sale_price_cents' => 2000]);
        $fixed = $this->article('A-2', ['cost_price_cents' => 1000, 'sale_price_cents' => 2000]);
        $this->link($article, $old, true);
        $this->link($fixed, $old, true);
        // No proposal follows for a price that is right already, was ignored before, or belongs to an archived article.
        $ids = [$article->id, $fixed->id];
        foreach ([['sale_price_cents' => 3000], ['price_proposal_dismissed_cents' => 3000], ['archived_at' => now()]] as $index => $values) {
            $quiet = $this->article('B-'.$index, ['price_mode' => Article::PRICE_FACTOR, 'cost_price_cents' => 1000, 'sale_price_cents' => 2000, ...$values]);
            $this->link($quiet, $old, true);
            $ids[] = $quiet->id;
        }
        $body = ['ids' => $ids, 'supplier_id' => $chosen->id, 'preview' => true];

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson(self::ROUTE, [...$body, 'mode' => 'replace'])->assertOk()->assertJsonPath('rows.0.sale', ['before' => 2000, 'after' => 3000])->assertJsonPath('rows.1.sale', null)
            ->assertJsonPath('rows.2.sale', null)->assertJsonPath('rows.3.sale', null)->assertJsonPath('rows.4.sale', null);
        $this->postJson(self::ROUTE, [...$body, 'mode' => 'add'])->assertOk()->assertJsonPath('rows.0.sale', null);

        $this->postJson(self::ROUTE, [...$body, 'mode' => 'replace', 'preview' => false])->assertOk();
        $this->assertSame(2000, $article->refresh()->sale_price_cents);
    }
}
