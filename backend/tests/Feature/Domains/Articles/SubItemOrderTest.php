<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Articles\SubItems\SubItemLinks;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Loose articles under a (new or existing) group, the order of the sub-articles, "Losmaken" and "Verplaatsen"
 * (Melding: TAK-0081).
 */
final class SubItemOrderTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private function loose(string $code, string $name = 'Motor'): string
    {
        return $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => $code, 'name' => $name])));
    }

    private function group(string $code): string
    {
        return $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => $code, 'name' => "Groep {$code}"]), 'is_group' => true, 'options' => [['name' => 'Vermogen', 'values' => ['0,5 kW']]]]));
    }

    /**
     * @return list<string>
     */
    private function subCodes(string $groupId): array
    {
        $rows = $this->getJson("/api/articles/{$groupId}")->assertOk()->json('sub_items');
        $this->assertIsArray($rows);

        return array_values(array_map(static fn (mixed $row): string => is_array($row) && is_string($row['code'] ?? null) ? $row['code'] : '', $rows));
    }

    public function test_guest_401_and_without_right_403(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson("/api/articles/{$id}/link-items", [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->postJson("/api/articles/{$id}/link-items", [])->assertForbidden();
        $this->putJson("/api/articles/{$id}/sub-items/order", [])->assertForbidden();
        $this->postJson("/api/articles/{$id}/regroup", [])->assertForbidden();
    }

    public function test_merge_keeps_the_given_order_not_the_code_order(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $first = $this->loose('M-1');
        $second = $this->loose('M-2');
        $third = $this->loose('M-3');

        $groupId = $this->postJson('/api/articles/merge', [
            'ids' => [$third, $first, $second], 'code' => 'MOT', 'name' => 'Motor', 'attribute_name' => 'Vermogen',
            'values' => [$first => '1 kW', $second => '2 kW', $third => '3 kW'],
        ])->assertCreated()->json('id');
        $this->assertIsString($groupId);

        $this->assertSame(['M-3', 'M-1', 'M-2'], $this->subCodes($groupId));
        $listed = $this->getJson("/api/articles?group={$groupId}&per_page=50")->assertOk()->json('data');
        $this->assertIsArray($listed);
        $this->assertSame(['M-3', 'M-1', 'M-2'], array_column($listed, 'code'));
    }

    public function test_loose_articles_join_an_existing_group_after_the_ones_it_has_and_reorder_works(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->group('GRP');
        $first = $this->loose('L-1');
        $second = $this->loose('L-2');
        $third = $this->loose('L-3');

        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$second, $first], 'attribute_name' => 'Vermogen', 'values' => [$first => '1 kW', $second => '2 kW']])->assertOk();
        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$third], 'attribute_name' => 'Vermogen', 'values' => [$third => '3 kW']])->assertOk();
        $this->assertSame(['L-2', 'L-1', 'L-3'], $this->subCodes($group));
        $this->assertSame([['name' => 'Vermogen', 'values' => ['0,5 kW', '2 kW', '1 kW', '3 kW']]], Article::query()->findOrFail($group)->options);

        $this->putJson("/api/articles/{$group}/sub-items/order", ['ids' => [$third, $second, $first]])->assertOk();
        $this->assertSame(['L-3', 'L-2', 'L-1'], $this->subCodes($group));
    }

    public function test_a_variant_value_may_be_as_long_as_an_article_name_and_a_longer_one_names_the_article(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->group('GRP');
        $long = $this->loose('L-LONG');
        $tooLong = $this->loose('L-TOO');
        $name = 'Stroomkabel 4 x 1,5 – 10 meter t.b.v. Franklin motor met connector';

        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$tooLong], 'attribute_name' => 'Vermogen', 'values' => [$tooLong => str_repeat('x', 201)]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('values')
            ->assertJsonPath('errors.values.0', 'Variantnaam van L-TOO is te lang (max. 200 tekens).');
        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$long], 'attribute_name' => 'Vermogen', 'values' => [$long => $name]])->assertOk();
        $this->assertSame(['Vermogen' => $name], Article::query()->findOrFail($long)->sub_values);
    }

    public function test_a_derived_sub_article_name_that_is_too_long_is_refused_instead_of_failing(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->idOf($this->postJson('/api/articles', [
            ...$this->articleInput(['code' => 'LNG', 'name' => str_repeat('g', 190)]),
            'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['0,5 kW']]],
        ]));

        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => str_repeat('x', 50)], 'code' => 'LNG-1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('values.Maat');
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => str_repeat('x', 50)], 'code' => 'LNG-1', 'name' => 'Eigen naam'])->assertCreated();
    }

    public function test_linked_articles_come_after_sub_articles_without_a_saved_order(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->group('GRP');
        $old = $this->loose('Z-OLD');
        $new = $this->loose('A-NEW');
        // A sub-article from before the order existed: group set, sub_sort still 0.
        Article::query()->whereKey($old)->update(['group_id' => $group, 'sub_values' => json_encode(['Vermogen' => '9 kW'])]);

        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$new], 'attribute_name' => 'Vermogen', 'values' => [$new => '1 kW']])->assertOk();

        $this->assertSame(['Z-OLD', 'A-NEW'], $this->subCodes($group));
    }

    public function test_linking_refuses_a_taken_value_an_other_unit_and_a_sub_article(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->group('GRP');
        $first = $this->loose('L-1');
        $second = $this->loose('L-2');
        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$first], 'attribute_name' => 'Vermogen', 'values' => [$first => '1 kW']])->assertOk();

        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$second], 'attribute_name' => 'Vermogen', 'values' => [$second => '1 KW']])->assertUnprocessable()->assertJsonValidationErrors('values');
        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$first], 'attribute_name' => 'Vermogen', 'values' => [$first => '5 kW']])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$second], 'attribute_name' => 'Vermogen', 'values' => [$second => '']])->assertUnprocessable()->assertJsonValidationErrors('values');
        $this->postJson("/api/articles/{$second}/link-items", ['ids' => [$first], 'attribute_name' => 'Vermogen', 'values' => [$first => '5 kW']])->assertUnprocessable()->assertJsonValidationErrors('article');
    }

    public function test_reorder_refuses_an_article_of_another_group(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->group('GRP');
        $loose = $this->loose('L-1');

        $this->putJson("/api/articles/{$group}/sub-items/order", ['ids' => [$loose]])->assertUnprocessable()->assertJsonValidationErrors('ids');
    }

    public function test_detach_and_move_keep_the_article(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $from = $this->group('GRP-A');
        $to = $this->group('GRP-B');
        $first = $this->loose('L-1');
        $second = $this->loose('L-2');
        $this->postJson("/api/articles/{$from}/link-items", ['ids' => [$first, $second], 'attribute_name' => 'Vermogen', 'values' => [$first => '1 kW', $second => '2 kW']])->assertOk();

        $this->postJson("/api/articles/{$first}/regroup", ['group_id' => $to, 'attribute_name' => 'Vermogen', 'value' => '1,1 kW'])->assertOk();
        $moved = Article::query()->findOrFail($first);
        $this->assertSame($to, $moved->group_id);
        $this->assertSame(['Vermogen' => '1,1 kW'], $moved->sub_values);
        $this->assertSame([['name' => 'Vermogen', 'values' => ['0,5 kW', '2 kW']]], Article::query()->findOrFail($from)->options);
        $this->assertSame([['name' => 'Vermogen', 'values' => ['0,5 kW', '1,1 kW']]], Article::query()->findOrFail($to)->options);

        $this->postJson("/api/articles/{$second}/regroup", [])->assertOk();
        $loose = Article::query()->findOrFail($second);
        $this->assertNull($loose->group_id);
        $this->assertSame([], $loose->sub_values);
        $this->assertSame('L-2', $loose->code);
        $this->assertSame([['name' => 'Vermogen', 'values' => ['0,5 kW']]], Article::query()->findOrFail($from)->options);

        $this->postJson("/api/articles/{$second}/regroup", [])->assertUnprocessable()->assertJsonValidationErrors('article');
    }

    /** @return array{string, string, list<string>} two groups, the first with three sub-articles */
    private function seriesToMove(): array
    {
        $from = $this->group('GRP-A');
        $ids = [$this->loose('L-1'), $this->loose('L-2'), $this->loose('L-3')];
        $this->postJson("/api/articles/{$from}/link-items", ['ids' => $ids, 'values' => [$ids[0] => '1 kW', $ids[1] => '2 kW', $ids[2] => '3 kW']])->assertOk();

        return [$from, $this->group('GRP-B'), $ids];
    }

    public function test_several_sub_articles_move_to_another_group_in_one_go(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$from, $to, $ids] = $this->seriesToMove();
        $there = $this->loose('B-9');
        $this->postJson("/api/articles/{$to}/link-items", ['ids' => [$there], 'values' => [$there => '9 kW']])->assertOk();
        Article::query()->whereKey($ids[0])->update(['archived_at' => now(), 'sale_price_cents' => 1234]);
        $body = ['ids' => [$ids[2], $ids[0]], 'values' => [$ids[0] => '1,1 kW', $ids[2] => '3 kW']];

        $this->postJson("/api/articles/{$to}/link-items", $body)->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson("/api/articles/{$to}/link-items", [...$body, 'move' => true])->assertOk();

        $this->assertSame(['B-9', 'L-3', 'L-1'], $this->subCodes($to));
        $this->assertSame(['L-2'], $this->subCodes($from));
        $this->assertSame([['name' => 'Vermogen', 'values' => ['0,5 kW', '2 kW']]], Article::query()->findOrFail($from)->options);
        $this->assertSame([['name' => 'Vermogen', 'values' => ['0,5 kW', '9 kW', '3 kW', '1,1 kW']]], Article::query()->findOrFail($to)->options);
        $moved = Article::query()->findOrFail($ids[0]);
        $this->assertSame(['L-1', 1234, ['Vermogen' => '1,1 kW']], [$moved->code, $moved->sale_price_cents, $moved->sub_values]);
    }

    public function test_sub_articles_move_to_a_new_group_also_one_of_them(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$from, , $ids] = $this->seriesToMove();
        $body = ['ids' => [$ids[1], $ids[0]], 'code' => 'NEW', 'name' => 'Nieuwe motor', 'values' => [$ids[0] => '1 kW', $ids[1] => '2 kW']];

        $this->postJson('/api/articles/merge', $body)->assertUnprocessable()->assertJsonValidationErrors('ids');
        $new = $this->idOf($this->postJson('/api/articles/merge', [...$body, 'move' => true]));
        $this->assertSame(['L-2', 'L-1'], $this->subCodes($new));
        $this->assertSame(['L-3'], $this->subCodes($from));
        $this->assertSame([['name' => 'Vermogen', 'values' => ['0,5 kW', '3 kW']]], Article::query()->findOrFail($from)->options);
        $one = $this->idOf($this->postJson('/api/articles/merge', ['ids' => [$ids[2]], 'code' => 'ONE', 'name' => 'Losse serie', 'values' => [$ids[2] => '3 kW'], 'move' => true]));
        $this->assertSame(['L-3'], $this->subCodes($one));
        $this->assertSame([], $this->subCodes($from));
    }

    public function test_a_refused_move_moves_nothing(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$from, $to, $ids] = $this->seriesToMove();
        $url = "/api/articles/{$to}/link-items";
        $pair = [$ids[0], $ids[1]];
        $this->postJson($url, ['ids' => $pair, 'values' => [$ids[0] => '1 kW', $ids[1] => '1 KW'], 'move' => true])->assertUnprocessable()->assertJsonValidationErrors('values');
        $this->postJson('/api/articles/merge', ['ids' => $pair, 'code' => 'NEW', 'name' => 'Nieuw', 'values' => [$ids[0] => '1 kW', $ids[1] => '1 KW'], 'move' => true])->assertUnprocessable()->assertJsonValidationErrors('values');
        $this->postJson("/api/articles/{$from}/link-items", ['ids' => [$ids[0]], 'values' => [$ids[0] => '7 kW'], 'move' => true])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson($url, ['ids' => [$ids[0], $from], 'values' => [$ids[0] => '1 kW', $from => '2 kW'], 'move' => true])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->assertSame(['L-1', 'L-2', 'L-3'], $this->subCodes($from));
        $this->assertSame([], $this->subCodes($to));
    }

    public function test_someone_else_changed_an_article_meanwhile_so_nothing_moves(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [, $to, $ids] = $this->seriesToMove();
        $links = new SubItemLinks;
        $group = Article::query()->findOrFail($to);
        $first = Article::query()->findOrFail($ids[0]);
        $links->lock([$first], $group, 'Vermogen', [$first->id => '1 kW']);
        foreach ([['sub_values' => '{"Vermogen":"8 kW"}'], ['vat_rate' => 9], ['group_id' => $to]] as $change) {
            $stale = Article::query()->findOrFail($ids[0]);
            Article::query()->whereKey($ids[0])->toBase()->update($change);
            $this->assertRefused(fn () => $links->lock([$stale], $group, 'Vermogen', [$stale->id => '77 kW']));
        }
        // The first one hangs there now, so its value is taken.
        $second = Article::query()->findOrFail($ids[1]);
        $this->assertRefused(fn () => $links->lock([$second], $group, 'Vermogen', [$second->id => '8 KW']));
    }

    private function assertRefused(\Closure $attempt): void
    {
        try {
            $attempt();
        } catch (ValidationException $refused) {
            $this->assertArrayHasKey('ids', $refused->errors());

            return;
        }
        $this->fail('Nothing was refused.');
    }

    public function test_a_value_that_another_sub_article_still_uses_stays_in_the_old_group(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$from, $to, $ids] = $this->seriesToMove();
        Article::query()->findOrFail($from)->forceFill(['options' => [['name' => 'Maat', 'values' => ['16', '20', '25']], ['name' => 'Kleur', 'values' => ['rood']]]])->save();
        foreach (['16', '20', '25'] as $index => $size) {
            Article::query()->findOrFail($ids[$index])->forceFill(['sub_values' => ['Maat' => $size, 'Kleur' => 'rood']])->save();
        }
        $this->postJson("/api/articles/{$to}/link-items", ['ids' => [$ids[0]], 'values' => [$ids[0] => '16 rood'], 'move' => true])->assertOk();
        $this->postJson("/api/articles/{$ids[1]}/regroup", [])->assertOk();
        $this->assertSame([['name' => 'Maat', 'values' => ['25']], ['name' => 'Kleur', 'values' => ['rood']]], Article::query()->findOrFail($from)->options);
    }

    public function test_the_pictures_of_the_old_group_go_along(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        [$from, $to, $ids] = $this->seriesToMove();
        (new ArticleImage)->forceFill(['article_id' => $from, 'name' => 'pomp', 'mime' => 'image/png', 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'content_hash' => 'abc', 'data' => 'geheim'])->save();
        $count = static fn (string $id): int => ArticleImage::query()->where('article_id', $id)->count();

        $this->postJson("/api/articles/{$to}/link-items", ['ids' => [$ids[0]], 'values' => [$ids[0] => '1 kW'], 'move' => true])->assertOk();
        $this->assertSame([1, 0], [$count($ids[0]), $count($to)]);
        // A new group gets them once, for all its sub-articles.
        $new = $this->idOf($this->postJson('/api/articles/merge', ['ids' => [$ids[1], $ids[2]], 'code' => 'NEW', 'name' => 'Nieuw', 'values' => [$ids[1] => '2 kW', $ids[2] => '3 kW'], 'move' => true]));
        $this->assertSame([1, 0, 0], [$count($new), $count($ids[1]), $count($ids[2])]);
    }
}
