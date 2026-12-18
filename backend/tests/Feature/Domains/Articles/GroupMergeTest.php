<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Webshop\Redirects\ShopRedirects;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Merging article groups (main products) into one (Melding: TAK-0194): the merge, its refusals and rights, and the
 * redirect records.
 */
final class GroupMergeTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /**
     * A group with sub-articles, one per given value.
     *
     * @param  list<string>  $values
     * @return array{group: string, subs: list<string>}
     */
    private function group(string $code, array $values, ?string $categoryId = null): array
    {
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => $code, 'name' => "Groep {$code}", ...($categoryId === null ? [] : ['category_id' => $categoryId])]), 'is_group' => true]));
        $subs = [];
        foreach ($values as $value) {
            $subs[] = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => "{$code}-{$value}", 'name' => "{$code} {$value}", ...($categoryId === null ? [] : ['category_id' => $categoryId])])));
        }
        if ($subs !== []) {
            $this->postJson("/api/articles/{$group}/link-items", ['ids' => $subs, 'attribute_name' => 'Variant', 'values' => array_combine($subs, $values)])->assertOk();
        }

        return ['group' => $group, 'subs' => $subs];
    }

    /**
     * @param  array{group: string, subs: list<string>}  $keep
     * @param  array{group: string, subs: list<string>}  $other
     * @param  list<string>  $order
     * @param  array<string, string>  $values
     * @return array<string, mixed>
     */
    private function body(array $keep, array $other, array $order, array $values): array
    {
        return ['keep_id' => $keep['group'], 'group_ids' => [$keep['group'], $other['group']], 'sub_ids' => $order, 'values' => $values];
    }

    public function test_guest_401_and_without_right_403(): void
    {
        $this->postJson('/api/articles/merge-groups', [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/articles/merge-groups', [])->assertForbidden();
    }

    public function test_merges_the_sub_articles_under_the_kept_group_and_archives_the_other(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $keep = $this->group('WC-64', ['16', '20']);
        $other = $this->group('WC-64-2', ['25', '32']);
        $stock = Article::query()->findOrFail($other['subs'][0])->only(['code', 'sale_price_cents', 'vat_rate']);
        $order = [$keep['subs'][0], $keep['subs'][1], $other['subs'][1], $other['subs'][0]];
        $values = [$keep['subs'][0] => '16', $keep['subs'][1] => '20', $other['subs'][0] => '25', $other['subs'][1] => '32'];

        $this->postJson('/api/articles/merge-groups', $this->body($keep, $other, $order, $values))->assertOk()
            ->assertJsonPath('moved', 2)->assertJsonPath('archived.0', 'WC-64-2');

        $this->assertSame($order, Article::query()->where('group_id', $keep['group'])->orderBy('sub_sort')->pluck('id')->all());
        $this->assertSame(0, Article::query()->where('group_id', $other['group'])->count());
        $this->assertNotNull(Article::query()->findOrFail($other['group'])->archived_at);
        $this->assertNull(Article::query()->findOrFail($keep['group'])->archived_at);
        $this->assertSame($stock, Article::query()->findOrFail($other['subs'][0])->only(['code', 'sale_price_cents', 'vat_rate']));
        $this->assertSame(['Variant' => '25'], Article::query()->findOrFail($other['subs'][0])->sub_values);
        $this->assertSame([['name' => 'Variant', 'values' => ['16', '20', '32', '25']]], Article::query()->findOrFail($keep['group'])->options);
    }

    public function test_a_changed_option_value_is_saved_and_duplicates_are_refused(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $keep = $this->group('WC-64', ['16']);
        $other = $this->group('WC-64-2', ['16']);
        $order = [$keep['subs'][0], $other['subs'][0]];

        $this->postJson('/api/articles/merge-groups', $this->body($keep, $other, $order, [$keep['subs'][0] => '16', $other['subs'][0] => '16']))
            ->assertUnprocessable()->assertJsonValidationErrors('values');
        $this->postJson('/api/articles/merge-groups', $this->body($keep, $other, $order, [$keep['subs'][0] => '16 mm', $other['subs'][0] => '16 MM']))
            ->assertUnprocessable()->assertJsonValidationErrors('values');
        $this->postJson('/api/articles/merge-groups', $this->body($keep, $other, $order, [$keep['subs'][0] => '16', $other['subs'][0] => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('values');
        $this->assertNull(Article::query()->findOrFail($other['group'])->archived_at);

        $this->postJson('/api/articles/merge-groups', $this->body($keep, $other, $order, [$keep['subs'][0] => '16', $other['subs'][0] => '16 (2)']))->assertOk();
        $this->assertSame(['Variant' => '16 (2)'], Article::query()->findOrFail($other['subs'][0])->sub_values);
    }

    public function test_refuses_a_list_that_does_not_match_and_groups_that_do_not_qualify(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $keep = $this->group('WC-64', ['16']);
        $other = $this->group('WC-64-2', ['20']);
        $values = [$keep['subs'][0] => '16', $other['subs'][0] => '20'];

        // A sub-article missing from the list.
        $this->postJson('/api/articles/merge-groups', $this->body($keep, $other, [$keep['subs'][0]], [$keep['subs'][0] => '16']))->assertUnprocessable()->assertJsonValidationErrors('sub_ids');
        // The kept group is not among the chosen groups.
        $this->postJson('/api/articles/merge-groups', [...$this->body($keep, $other, [$keep['subs'][0], $other['subs'][0]], $values), 'keep_id' => (string) Str::uuid7()])->assertUnprocessable()->assertJsonValidationErrors('keep_id');
        // A loose article is no group.
        $loose = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'LOS-1', 'name' => 'Los'])));
        $this->postJson('/api/articles/merge-groups', [...$this->body($keep, $other, [$keep['subs'][0], $other['subs'][0]], $values), 'group_ids' => [$keep['group'], $loose]])->assertUnprocessable()->assertJsonValidationErrors('group_ids');
        $this->postJson("/api/articles/{$other['group']}/archive")->assertOk();
        $this->postJson('/api/articles/merge-groups', $this->body($keep, $other, [$keep['subs'][0], $other['subs'][0]], $values))->assertUnprocessable()->assertJsonValidationErrors('group_ids');
        $this->assertSame(1, Article::query()->where('group_id', $keep['group'])->count());
    }

    public function test_the_redirect_table_keeps_one_page_per_old_address(): void
    {
        $redirects = app(ShopRedirects::class);
        $redirects->add(ShopRedirects::PRODUCT, 'oud', ShopRedirects::PRODUCT, 'midden');
        $redirects->add(ShopRedirects::PRODUCT, 'midden', ShopRedirects::PRODUCT, 'nieuw');

        $this->assertSame('/product/nieuw/', $redirects->pathFor(ShopRedirects::PRODUCT, 'oud'));
        $this->assertSame('/product/nieuw/', $redirects->pathFor(ShopRedirects::PRODUCT, 'midden'));
        // A page that exists again is no longer redirected.
        $redirects->add(ShopRedirects::PRODUCT, 'nieuw', ShopRedirects::PRODUCT, 'ergens');
        $this->assertSame('/product/ergens/', $redirects->pathFor(ShopRedirects::PRODUCT, 'oud'));
        $this->assertNull($redirects->pathFor(ShopRedirects::CATEGORY, 'oud'));
    }
}
