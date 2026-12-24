<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Composition\ArticleComponent;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Composed products (ADR 0174, Melding: TAK-0373): saving the parts, the checks and the prices that follow the parts.
 */
final class ArticleCompositionTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private function part(string $code, ?int $cost, ?int $sale, string $unit = 'st'): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Onderdeel '.$code, 'unit' => $unit, 'cost_price_cents' => $cost, 'sale_price_cents' => $sale])->save();

        return $article;
    }

    /**
     * The example of the request: 5 × 8,20 + 6 × 12,40 + 0,6 × 6,00 + 1 × 3,20 = 122,20; cost 61,00.
     *
     * @return list<array{article_id: string, quantity: string}>
     */
    private function parts(): array
    {
        return [
            ['article_id' => $this->part('KRAAN', 410, 820)->id, 'quantity' => '5'],
            ['article_id' => $this->part('KOPPEL', 620, 1240)->id, 'quantity' => '6'],
            ['article_id' => $this->part('BUIS', 300, 600, 'm')->id, 'quantity' => '0.6'],
            ['article_id' => $this->part('STOP', 150, 300)->id, 'quantity' => '1'],
        ];
    }

    /** @param  list<array{article_id: string, quantity: string}>|null  $parts */
    private function composed(?array $parts = null): string
    {
        return $this->idOf($this->postJson('/api/articles', $this->articleInput([
            'code' => 'SET-1', 'price_mode' => 'onderdelen', 'components' => $parts ?? $this->parts(), 'composition_fixed_cents' => 2500,
        ]))->assertCreated());
    }

    public function test_guest_and_user_without_rights_cannot_preview(): void
    {
        $this->postJson('/api/articles/composition/preview', ['components' => []])->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->postJson('/api/articles/composition/preview', ['components' => []])->assertForbidden();
    }

    public function test_the_prices_are_the_sum_of_the_parts_plus_the_fixed_amount(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $parts = $this->parts();

        // 41,00 + 74,40 + 3,60 + 3,00 = 122,00; cost 20,50 + 37,20 + 1,80 + 1,50 = 61,00.
        $this->postJson('/api/articles/composition/preview', ['components' => $parts, 'composition_fixed_cents' => 2500])->assertOk()
            ->assertJsonPath('lines.2.quantity', '0.6')
            ->assertJsonPath('lines.2.sale_total_cents', 360)
            ->assertJsonPath('parts_sale_price_cents', 12200)
            ->assertJsonPath('parts_cost_price_cents', 6100)
            ->assertJsonPath('total_sale_price_cents', 14700);

        $id = $this->composed($parts);
        $this->getJson("/api/articles/{$id}")->assertOk()
            ->assertJsonPath('sale_price_cents', 14700)
            ->assertJsonPath('cost_price_cents', 6100)
            ->assertJsonPath('price_mode', 'onderdelen')
            ->assertJsonPath('composition.total_sale_price_cents', 14700)
            ->assertJsonCount(4, 'composition.lines');
    }

    public function test_the_prices_follow_a_part_the_quantity_and_the_fixed_amount_however_they_are_written(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->composed();
        $article = Article::query()->findOrFail($id);

        DB::table('articles')->where('code', 'KRAAN')->update(['sale_price_cents' => 920, 'cost_price_cents' => 500, 'transport_cost_cents' => 10]);
        $article->refresh();
        $this->assertSame(15200, $article->sale_price_cents);
        $this->assertSame(6600, $article->cost_price_cents);

        DB::table('articles')->where('id', $id)->update(['composition_fixed_cents' => 0]);
        ArticleComponent::query()->where('article_id', $id)->orderBy('sort')->firstOrFail()->update(['quantity' => '4']);
        $article->refresh();
        $this->assertSame(11780, $article->sale_price_cents);

        // An own cost price never stays: it always comes from the parts.
        DB::table('articles')->where('id', $id)->update(['cost_price_cents' => 1]);
        $this->assertSame(6090, $article->refresh()->cost_price_cents);

        // A part without a sale price: unknown, never a guess.
        DB::table('articles')->where('code', 'STOP')->update(['sale_price_cents' => null]);
        $this->assertNull($article->refresh()->sale_price_cents);
    }

    public function test_a_composed_product_can_have_a_normal_sale_price(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['components' => $this->parts()]))->assertCreated());

        $article = Article::query()->findOrFail($id);
        $this->assertSame(1995, $article->sale_price_cents);
        $this->assertSame(6100, $article->cost_price_cents);
        DB::table('articles')->where('code', 'KRAAN')->update(['sale_price_cents' => 9999]);
        $this->assertSame(1995, $article->refresh()->sale_price_cents);
    }

    public function test_saving_without_the_parts_keeps_them_and_an_empty_list_makes_it_a_normal_article(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->composed();

        $this->putJson("/api/articles/{$id}", $this->articleInput(['code' => 'SET-1', 'price_mode' => 'onderdelen']))->assertOk()->assertJsonPath('sale_price_cents', 14700);
        $this->assertSame(4, ArticleComponent::query()->where('article_id', $id)->count());

        $this->putJson("/api/articles/{$id}", $this->articleInput(['code' => 'SET-1', 'components' => []]))->assertOk()
            ->assertJsonPath('composition', null)->assertJsonPath('sale_price_cents', 1995)->assertJsonPath('cost_price_cents', 1000);
        $this->assertSame(0, ArticleComponent::query()->count());
    }

    public function test_wrong_parts_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $parts = $this->parts();
        $id = $this->composed($parts);
        $loose = $this->part('LOS', 100, 200);
        $group = new Article;
        $group->forceFill(['code' => 'GROEP', 'name' => 'Groep', 'unit' => 'st', 'is_group' => true])->save();
        $archived = $this->part('OUD', 100, 200);
        $archived->forceFill(['archived_at' => now()])->save();
        $foreign = $this->part('ANDER', 100, 200);
        DB::table('articles')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $line = static fn (string $article, string $quantity = '1'): array => ['article_id' => $article, 'quantity' => $quantity];

        foreach ([
            'nested' => [$line($id)], 'twice' => [$line($loose->id), $line($loose->id)], 'group' => [$line($group->id)],
            'archived' => [$line($archived->id)], 'unknown' => [$line((string) Str::uuid7())],
            'other tenant' => [$line($foreign->id)],
        ] as $composition) {
            $this->postJson('/api/articles', $this->articleInput(['code' => 'NEW-1', 'components' => $composition]))
                ->assertUnprocessable()->assertJsonValidationErrors(['components']);
        }
        $this->postJson('/api/articles', $this->articleInput(['code' => 'NEW-1', 'components' => [$line($loose->id, '0')]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['components.0.quantity']);
        $this->putJson("/api/articles/{$id}", $this->articleInput(['code' => 'SET-1', 'components' => [$line($id)]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['components']);
        // A part cannot become a composed product itself.
        $this->putJson("/api/articles/{$parts[0]['article_id']}", $this->articleInput(['code' => 'KRAAN', 'components' => [$line($loose->id)]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['components']);
    }

    public function test_a_part_in_use_cannot_be_archived_or_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $parts = $this->parts();
        $id = $this->composed($parts);
        $part = $parts[0]['article_id'];

        $this->postJson("/api/articles/{$part}/archive")->assertUnprocessable();
        $this->assertGreaterThanOrEqual(400, $this->deleteJson("/api/articles/{$part}")->getStatusCode());
        $this->assertNotNull(Article::query()->find($part));

        $this->postJson("/api/articles/{$id}/archive")->assertSuccessful();
        $this->postJson("/api/articles/{$part}/archive")->assertSuccessful();
    }

    public function test_an_archived_composed_product_cannot_come_back_nested_or_without_its_parts(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $parts = $this->parts();
        $id = $this->composed($parts);
        $part = $parts[0]['article_id'];
        $loose = $this->part('LOS', 100, 200);
        $this->postJson("/api/articles/{$id}/archive")->assertSuccessful();

        // Still a part of the archived product, so it cannot become composed itself.
        $this->putJson("/api/articles/{$part}", $this->articleInput(['code' => 'KRAAN', 'components' => [['article_id' => $loose->id, 'quantity' => '1']]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['components']);

        $this->postJson("/api/articles/{$part}/archive")->assertSuccessful();
        $this->postJson("/api/articles/{$id}/restore")->assertUnprocessable()->assertJsonValidationErrors(['article']);
        $this->postJson('/api/articles/bulk', ['action' => 'restore', 'ids' => [$id]])->assertOk()->assertJsonPath('done', 0)->assertJsonPath('blocked.0.id', $id);
        $this->assertNotNull(Article::query()->findOrFail($id)->archived_at);

        // Together with the part, or after it, the product comes back.
        $this->postJson('/api/articles/bulk', ['action' => 'restore', 'ids' => [$id, $part]])->assertOk()->assertJsonPath('done', 2)->assertJsonPath('blocked', []);
        $this->postJson("/api/articles/{$id}/archive")->assertSuccessful();
        $this->postJson("/api/articles/{$id}/restore")->assertOk()->assertJsonPath('archived', false);
    }

    public function test_a_group_does_not_come_back_with_a_composed_sub_article_that_misses_a_part(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $part = $this->part('LOS', 100, 200);
        $group = new Article;
        $group->forceFill(['code' => 'GROEP', 'name' => 'Groep', 'unit' => 'st', 'is_group' => true])->save();
        $sub = $this->part('SUB', null, null);
        $sub->forceFill(['group_id' => $group->id])->save();
        $plain = $this->part('SUB-2', 100, 200);
        $plain->forceFill(['group_id' => $group->id])->save();
        (new ArticleComponent)->forceFill(['article_id' => $sub->id, 'component_id' => $part->id, 'quantity' => '1', 'sort' => 1])->save();
        $this->postJson("/api/articles/{$group->id}/archive")->assertSuccessful();
        $this->postJson("/api/articles/{$part->id}/archive")->assertSuccessful();

        $this->postJson("/api/articles/{$group->id}/restore")->assertUnprocessable();
        $this->postJson('/api/articles/bulk', ['action' => 'restore', 'ids' => [$group->id]])->assertOk()->assertJsonPath('blocked.0.id', $group->id);
        // Selected with its sub-articles nothing comes back either: no composed one without its part, no other one under an
        // archived group.
        foreach ([[$group->id, $sub->id], [$group->id, $plain->id], [$sub->id, $group->id, $plain->id]] as $ids) {
            $this->postJson('/api/articles/bulk', ['action' => 'restore', 'ids' => $ids])->assertOk()
                ->assertJsonPath('done', 0)->assertJsonCount(count($ids), 'blocked');
        }
        $this->assertSame(0, Article::query()->whereIn('id', [$group->id, $sub->id, $plain->id])->whereNull('archived_at')->count());
        $this->postJson('/api/articles/bulk', ['action' => 'restore', 'ids' => [$group->id, $sub->id, $part->id]])->assertOk()->assertJsonPath('done', 3);
        $this->assertNull($plain->refresh()->archived_at);
        $this->postJson("/api/articles/{$group->id}/archive")->assertSuccessful();
        $this->postJson("/api/articles/{$part->id}/archive")->assertSuccessful();
        $this->postJson("/api/articles/{$part->id}/restore")->assertOk();
        $this->postJson("/api/articles/{$group->id}/restore")->assertOk();
        $this->assertNull($sub->refresh()->archived_at);
    }

    /**
     * Another session stores a composition after this request was checked and before it is saved (Melding: TAK-0446): the
     * check runs again under the lock, so no circle or nested product is stored.
     *
     * @param  callable(): void  $other
     */
    private function betweenCheckAndSave(callable $other): void
    {
        $done = false;
        DB::listen(function (QueryExecuted $query) use (&$done, $other): void {
            if (! $done && str_contains($query->sql, 'pg_advisory_xact_lock') && str_contains((string) json_encode($query->bindings), 'article-compositions:')) {
                $done = true;
                $other();
            }
        });
    }

    /** Stores one part directly, as the other session does. */
    private function storePart(string $articleId, string $partId): void
    {
        (new ArticleComponent)->forceFill(['article_id' => $articleId, 'component_id' => $partId, 'quantity' => '2', 'sort' => 1])->save();
    }

    public function test_a_part_is_not_archived_while_a_composition_with_it_is_saved(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['alone', 'bulk'] as $way) {
            $part = $this->part('DEEL-'.$way, 100, 200);
            $set = $this->part('SET-'.$way, 100, 200);
            $this->betweenCheckAndSave(fn () => $this->storePart($set->id, $part->id));

            if ($way === 'alone') {
                $this->postJson("/api/articles/{$part->id}/archive")->assertUnprocessable()->assertJsonValidationErrors(['article']);
            } else {
                $this->postJson('/api/articles/bulk', ['action' => 'archive', 'ids' => [$part->id]])->assertOk()->assertJsonPath('done', 0)->assertJsonPath('blocked.0.id', $part->id);
            }
            $this->assertNull($part->refresh()->archived_at);
        }
    }

    public function test_a_composed_article_does_not_come_back_while_its_part_is_archived(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['alone', 'bulk'] as $way) {
            $part = $this->part('DEEL-'.$way, 100, 200);
            $set = $this->part('SET-'.$way, 100, 200);
            $this->storePart($set->id, $part->id);
            $set->forceFill(['archived_at' => now()])->save();
            $this->betweenCheckAndSave(static function () use ($part): void {
                Article::query()->whereKey($part->id)->update(['archived_at' => now()]);
            });

            if ($way === 'alone') {
                $this->postJson("/api/articles/{$set->id}/restore")->assertUnprocessable()->assertJsonValidationErrors(['article']);
            } else {
                $this->postJson('/api/articles/bulk', ['action' => 'restore', 'ids' => [$set->id]])->assertOk()->assertJsonPath('done', 0)->assertJsonPath('blocked.0.id', $set->id);
            }
            $this->assertNotNull($set->refresh()->archived_at);
        }
    }

    /** Melding: TAK-0459. The second request waits for the lock while the first one archives the group with its sub-article. */
    public function test_a_group_that_is_archived_twice_at_once_comes_back_with_its_sub_articles(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['alone', 'bulk'] as $way) {
            $group = $this->part('GROEP-'.$way, 100, 200);
            $group->forceFill(['is_group' => true])->save();
            $sub = $this->part('SUB-'.$way, 100, 200);
            $sub->forceFill(['group_id' => $group->id])->save();
            $first = now()->subMinute()->startOfSecond();
            $this->betweenCheckAndSave(static function () use ($group, $sub, $first): void {
                Article::query()->whereIn('id', [$group->id, $sub->id])->update(['archived_at' => $first]);
            });

            if ($way === 'alone') {
                $this->postJson("/api/articles/{$group->id}/archive")->assertOk()->assertJsonPath('archived', true);
            } else {
                $this->postJson('/api/articles/bulk', ['action' => 'archive', 'ids' => [$group->id]])->assertOk()->assertJsonPath('done', 0)->assertJsonPath('blocked', []);
            }
            $this->assertEquals($first, $group->refresh()->archived_at);
            $this->postJson("/api/articles/{$group->id}/restore")->assertOk();
            $this->assertNull($sub->refresh()->archived_at);
        }
    }

    public function test_two_saves_at_once_never_store_a_circle(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->part('A', 100, 200);
        $second = $this->part('B', 100, 200);
        $this->betweenCheckAndSave(fn () => $this->storePart($second->id, $first->id));

        $this->putJson("/api/articles/{$first->id}", $this->articleInput(['components' => [['article_id' => $second->id, 'quantity' => '3']]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['components']);
        $this->assertFalse(ArticleComponent::query()->where('article_id', $first->id)->exists());
    }

    public function test_a_new_article_never_gets_a_part_that_was_composed_meanwhile(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $part = $this->part('A', 100, 200);
        $other = $this->part('B', 100, 200);
        $this->betweenCheckAndSave(fn () => $this->storePart($part->id, $other->id));

        $this->postJson('/api/articles', $this->articleInput(['code' => 'SET-9', 'components' => [['article_id' => $part->id, 'quantity' => '1']]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['components']);
        $this->assertFalse(Article::query()->where('code', 'SET-9')->exists());
    }

    public function test_a_copy_never_gets_a_part_that_was_composed_meanwhile(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'SETS']), 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['20']]]])->assertCreated());
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '20'], 'code' => 'SET-20', 'sale_price_cents' => 300])->assertCreated();
        $original = Article::query()->where('code', 'SET-20')->firstOrFail();
        $part = $this->part('A', 100, 200);
        $other = $this->part('B', 100, 200);
        $this->storePart($original->id, $part->id);
        $this->betweenCheckAndSave(fn () => $this->storePart($part->id, $other->id));

        $this->postJson("/api/articles/{$original->id}/copy", ['values' => ['Maat' => '25'], 'code' => 'SET-25', 'sale_price_cents' => 300])
            ->assertUnprocessable()->assertJsonValidationErrors(['components']);
        $this->assertFalse(Article::query()->where('code', 'SET-25')->exists());
    }
}
