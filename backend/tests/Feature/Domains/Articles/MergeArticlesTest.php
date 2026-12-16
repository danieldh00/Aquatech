<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Merge\MergeSuggestions;
use App\Domains\Articles\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Merging loose articles into one article group: proposals from the names, the merge itself and its refusals.
 */
final class MergeArticlesTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    public function test_names_split_in_base_and_size_or_colour(): void
    {
        $this->assertSame(['kind' => 'Maat', 'base' => 'PE-buis', 'baseKey' => 'pe-buis', 'value' => '16 mm'], MergeSuggestions::splitName('PE-buis 16 mm'));
        $this->assertSame('50 × 25 × 50 mm', MergeSuggestions::splitName('Kast 50x25x50 mm')['value'] ?? null);
        $this->assertSame(['kind' => 'Kleur', 'base' => 'Slang', 'baseKey' => 'slang', 'value' => 'Zwart'], MergeSuggestions::splitName('Slang zwart'));
        $this->assertNull(MergeSuggestions::splitName('Sproeier'));
        $this->assertSame('PE-BUIS', MergeSuggestions::commonCodePrefix(['PE-BUIS-16', 'PE-BUIS-20']));
    }

    public function test_guest_401_and_without_right_403(): void
    {
        $this->getJson('/api/articles/merge-suggestions')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/articles/merge-suggestions')->assertForbidden();
        $this->postJson('/api/articles/merge', [])->assertForbidden();
    }

    public function test_suggests_and_merges_loose_articles(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $category = $this->category();
        $small = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'PEB-16', 'name' => 'PE-buis 16 mm', 'category_id' => $category->id])));
        $middle = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'PEB-20', 'name' => 'PE-buis 20 mm', 'category_id' => $category->id])));
        $large = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'PEB-25', 'name' => 'PE-buis 25 mm', 'category_id' => $category->id])));
        $this->postJson('/api/articles', $this->articleInput(['code' => 'LOS-1', 'name' => 'Losse sproeier']))->assertCreated();

        $suggestion = $this->getJson('/api/articles/merge-suggestions')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $this->assertIsArray($suggestion);
        $this->assertIsArray($suggestion['items']);
        $this->assertSame('PEB', $suggestion['code']);
        $this->assertSame('Maat', $suggestion['attribute_name']);
        $this->assertSame(['16 mm', '20 mm', '25 mm'], array_column($suggestion['items'], 'value'));

        $groupId = $this->postJson('/api/articles/merge', [
            'ids' => [$small, $middle, $large], 'code' => 'peb', 'name' => 'PE-buis', 'attribute_name' => 'Maat',
            'values' => [$small => '16 mm', $middle => '20 mm', $large => '25 mm'],
        ])->assertCreated()->json('id');
        $this->assertIsString($groupId);

        $group = Article::query()->findOrFail($groupId);
        $this->assertSame('PEB', $group->code);
        $this->assertTrue($group->is_group);
        $this->assertSame($category->id, $group->category_id);
        $this->assertSame([['name' => 'Maat', 'values' => ['16 mm', '20 mm', '25 mm']]], $group->options);
        $sub = Article::query()->findOrFail($small);
        $this->assertSame($groupId, $sub->group_id);
        $this->assertSame(['Maat' => '16 mm'], $sub->sub_values);
        $this->assertSame($category->id, $sub->category_id);
        $this->assertSame('PEB-16', $sub->code);
        $this->getJson('/api/articles/merge-suggestions')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_refuses_taken_code_duplicate_values_and_foreign_ids(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'name' => 'Buis 16 mm'])));
        $second = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-2', 'name' => 'Buis 20 mm'])));
        $body = ['ids' => [$first, $second], 'code' => 'A-1', 'name' => 'Buis', 'attribute_name' => 'Maat', 'values' => [$first => '16', $second => '20']];

        $this->postJson('/api/articles/merge', $body)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/articles/merge', [...$body, 'code' => 'BUIS', 'values' => [$first => '16', $second => '16']])->assertUnprocessable()->assertJsonValidationErrors('values');
        $this->postJson('/api/articles/merge', [...$body, 'code' => 'BUIS', 'ids' => [$first, (string) Str::uuid7()]])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson('/api/articles/merge', [...$body, 'code' => 'BUIS', 'ids' => [$first]])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->assertSame(0, Article::query()->where('is_group', true)->count());
    }

    public function test_refuses_articles_with_different_unit(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        Unit::query()->create(['name' => 'meter']);
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'name' => 'Buis 16 mm', 'unit' => 'st'])));
        $second = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-2', 'name' => 'Buis 20 mm', 'unit' => 'meter'])));
        $this->postJson('/api/articles/merge', ['ids' => [$first, $second], 'code' => 'BUIS', 'name' => 'Buis', 'attribute_name' => 'Maat', 'values' => [$first => '16', $second => '20']])
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
    }
}
