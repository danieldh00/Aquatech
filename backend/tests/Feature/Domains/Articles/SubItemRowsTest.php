<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\SubItems\ManufacturerNumber;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Manufacturer numbers in the Subartikelen list (Melding: TAK-0643): a pasted column is saved in one go and a number that
 * exists anywhere never leads to a second article.
 */
final class SubItemRowsTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private Article $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->staff()->create());
        $this->group = $this->article('S4', null, ['name' => 'DAB S4', 'is_group' => true, 'options' => [['name' => 'Variant', 'values' => ['4/9', '4/15']]]]);
    }

    /** @param  array<string, mixed>  $fields */
    private function article(string $code, ?Article $group = null, array $fields = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => $code, 'unit' => 'st', 'vat_rate' => 21, 'is_group' => false, 'options' => [], 'group_id' => $group?->id, ...$fields])->save();

        return $article;
    }

    private function sub(string $code, string $value, string $number = ''): Article
    {
        return $this->article($code, $this->group, ['name' => 'DAB S4 '.$value, 'sub_values' => ['Variant' => $value], 'manufacturer_code' => $number]);
    }

    /** @param  array<string, mixed>  $fields
     * @return array<string, mixed> */
    private static function newRow(string $number, string $code = '', string $value = '', array $fields = []): array
    {
        return ['id' => null, 'number' => $number, 'code' => $code, 'value' => $value, ...$fields];
    }

    /** @param  array<string, mixed>  $row
     * @return array{action: string, message: string, linkable: bool, article: array{id: string, code: string, name: string}|null} */
    private function checked(array $row): array
    {
        /** @var array{action: string, message: string, linkable: bool, article: array{id: string, code: string, name: string}|null} $answer */
        $answer = $this->postJson("/api/articles/{$this->group->id}/sub-items/check", ['rows' => [$row]])->assertOk()->json('rows.0');

        return $answer;
    }

    public function test_numbers_and_new_rows_are_saved_in_one_go_and_in_list_order(): void
    {
        [$first, $second] = [$this->sub('S4.9', '4/9'), $this->sub('S4.15', '4/15')];
        $loose = $this->article('LOS-1', null, ['name' => 'Pomp', 'manufacturer_code' => '60141238']);

        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [
            ['id' => $first->id, 'number' => ' 60141234 '],
            ['id' => $second->id, 'number' => '60141235'],
            self::newRow('60141237', 'S4.20', '4/20'),
            self::newRow('0060141238', '', '4/25'),
            self::newRow('60141239', 'S4.30', '4/30', ['name' => 'Eigen naam']),
        ]])->assertOk()->assertJsonPath('sub_items.0.manufacturer_code', '60141234')
            ->assertJsonPath('sub_items.*.code', ['S4.9', 'S4.15', 'S4.20', 'LOS-1', 'S4.30'])
            ->assertJsonPath('sub_items.2.name', 'DAB S4 4/20')->assertJsonPath('sub_items.4.name', 'Eigen naam');

        $this->assertSame(1, Article::query()->where('manufacturer_code', 'like', '%60141238')->count());
        $this->assertSame($this->group->id, $loose->refresh()->group_id);
        $this->assertSame(['4/9', '4/15', '4/20', '4/25', '4/30'], $this->group->refresh()->options[0]['values']);
        $new = Article::query()->where('code', 'S4.20')->firstOrFail();
        $this->assertNull($new->sale_price_cents);
        $this->assertFalse(ShopArticleTerms::query()->where('article_id', $new->id)->where('published', true)->exists());
    }

    public function test_checking_changes_nothing_and_one_bad_row_saves_nothing(): void
    {
        $first = $this->sub('S4.9', '4/9');
        $rows = ['rows' => [['id' => $first->id, 'number' => '1001'], self::newRow('1002')]];

        $this->postJson("/api/articles/{$this->group->id}/sub-items/check", $rows)->assertOk()
            ->assertJsonPath('rows.0.action', 'save')->assertJsonPath('rows.1.action', 'incomplete');
        $this->putJson("/api/articles/{$this->group->id}/sub-items", $rows)->assertUnprocessable()->assertJsonValidationErrors('rows.1');

        $this->assertSame('', $first->refresh()->manufacturer_code);
        $this->assertSame(2, Article::query()->count());
    }

    public function test_a_number_that_exists_anywhere_never_makes_a_second_article(): void
    {
        $other = $this->article('ANDER', null, ['name' => 'Andere serie', 'is_group' => true]);
        $this->article('A-1', $other, ['name' => 'Pomp A', 'sub_values' => ['Variant' => 'a'], 'manufacturer_code' => '0500 1']);
        $this->article('OUD', null, ['manufacturer_code' => '5002', 'archived_at' => now()]);
        $supplier = $this->article('GROOT', null);
        $link = new ArticleSupplier;
        $link->forceFill(['article_id' => $supplier->id, 'supplier_id' => $this->supplier()->id, 'supplier_sku' => '00 5003', 'order_qty' => 1])->save();
        $this->sub('S4.9', '4/9', '5004');

        $taken = $this->checked(self::newRow('5001', 'X1', 'x'));
        $this->assertSame('refuse', $taken['action']);
        $this->assertStringContainsString('hoofdproduct Andere serie', $taken['message']);
        $this->assertSame('refuse', $this->checked(self::newRow('5002', 'X1', 'x'))['action']);
        $this->assertSame('link', $this->checked(self::newRow('5003', 'X1', 'x'))['action']);
        $this->assertStringContainsString('staat in deze lijst', $this->checked(self::newRow('5 0 0 4', 'X1', 'x'))['message']);

        $before = Article::query()->count();
        foreach (['5001', '5002', '005004', "5001\u{00A0}"] as $number) {
            $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [self::newRow($number, 'X1', 'x')]])->assertUnprocessable();
        }
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [self::newRow('6001', 'X1', 'x'), self::newRow('0 6001', 'X2', 'y')]])
            ->assertUnprocessable()->assertJsonValidationErrors(['rows.1' => 'dubbel']);
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [self::newRow('5003', 'X1', 'x')]])->assertOk();
        $this->assertSame($before, Article::query()->count());
        $this->assertSame('5003', $supplier->refresh()->manufacturer_code);

        $own = $this->article('EIGEN', null, ['manufacturer_code' => '9001']);
        (new ArticleSupplier)->forceFill(['article_id' => $own->id, 'supplier_id' => $link->supplier_id, 'supplier_sku' => '9002', 'order_qty' => 1])->save();
        $this->assertStringContainsString('houdt fabrikantnummer 9001', $this->checked(self::newRow('9002', '', 'z'))['message']);
    }

    public function test_an_article_without_a_number_that_looks_the_same_is_a_question(): void
    {
        $alike = $this->article('WC-77', null, ['name' => 'dab S4 - 4/20']);
        $asked = $this->checked(self::newRow('7001', 'S4.20', '4/20'));
        $this->assertSame(['ask', true, $alike->id], [$asked['action'], $asked['linkable'], $asked['article']['id'] ?? null]);
        $this->assertSame('ask', $this->checked(self::newRow('WC-77', 'S4.21', '4/21'))['action']);
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [self::newRow('7001', 'S4.20', '4/20')]])->assertUnprocessable();

        $this->assertSame('create', $this->checked(self::newRow('7001', 'S4.20', '4/20', ['confirmed' => true]))['action']);
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [self::newRow('7001', '', '4/20', ['link_id' => $alike->id])]])->assertOk();
        $this->assertSame([$this->group->id, '7001'], [$alike->refresh()->group_id, $alike->manufacturer_code]);
    }

    public function test_an_existing_row_may_swap_but_not_take_a_number(): void
    {
        [$first, $second] = [$this->sub('S4.9', '4/9', '1'), $this->sub('S4.15', '4/15', '2')];
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [['id' => $first->id, 'number' => '2']]])->assertUnprocessable()
            ->assertJsonValidationErrors(['rows.0' => 'S4.15']);
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [['id' => $first->id, 'number' => '2'], ['id' => $second->id, 'number' => '1']]])->assertOk();
        $this->assertSame(['2', '1'], [$first->refresh()->manufacturer_code, $second->refresh()->manufacturer_code]);
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [['id' => $first->id, 'number' => ''], self::newRow('2', 'S4.20', '4/20')]])->assertOk();
        $this->assertSame('', $first->refresh()->manufacturer_code);
    }

    public function test_code_and_option_value_stay_unique(): void
    {
        $this->sub('S4.9', '4/9');
        $this->assertStringContainsString('S4.9', $this->checked(self::newRow('8001', 'S4.9', '4/10'))['message']);
        $this->assertStringContainsString('al van S4.9', $this->checked(self::newRow('8001', 'S4.10', '4/9', ['confirmed' => true]))['message']);
        $this->putJson("/api/articles/{$this->group->id}/sub-items", ['rows' => [self::newRow('8001', 'N1', '5/1'), self::newRow('8002', 'n1', '5/2'), self::newRow('8003', 'N3', '5/1')]])
            ->assertUnprocessable()->assertJsonValidationErrors(['rows.1', 'rows.2']);
    }

    public function test_a_field_that_is_too_long_is_told_at_its_own_row(): void
    {
        $rows = [self::newRow('8001', str_repeat('A', 60), '5/1'), self::newRow('8002', 'N2', '5/2', ['diameter' => '20 mm wijd', 'thread' => str_repeat('1', 30)])];
        $answers = $this->postJson("/api/articles/{$this->group->id}/sub-items/check", ['rows' => $rows])->assertOk()->json('rows');
        // This main product has no kind, so diameter and thread do not count.
        $this->assertSame(['refuse', 'create'], array_column($answers, 'action'));
    }

    public function test_a_copy_of_a_sub_article_starts_without_the_number(): void
    {
        $first = $this->sub('S4.9', '4/9', '60141234');
        $this->postJson("/api/articles/{$first->id}/copy", ['values' => ['Variant' => '4/10'], 'code' => 'S4.10'])->assertCreated();
        $this->assertSame('', Article::query()->where('code', 'S4.10')->firstOrFail()->manufacturer_code);
    }

    public function test_php_and_the_database_compare_numbers_the_same_way(): void
    {
        foreach (['00 12 ab', "\u{00A0}0012AB", '12AB', '0-12'] as $index => $number) {
            $article = $this->article('K'.$index, null);
            $article->getConnection()->table('articles')->where('id', $article->id)->update(['name' => ManufacturerNumber::clean($number)]);
            $this->assertSame(ManufacturerNumber::key($number), Article::query()->whereKey($article->id)->selectRaw(ManufacturerNumber::sqlKey('name').' as key')->value('key'));
        }
        $this->assertSame('', ManufacturerNumber::key(' 000 '));
    }

    public function test_sign_in_right_article_and_input_are_checked(): void
    {
        $sub = $this->sub('S4.9', '4/9');
        $loose = $this->article('LOS', null);
        $url = "/api/articles/{$this->group->id}/sub-items";
        $row = ['rows' => [['id' => $sub->id, 'number' => '1']]];
        $this->putJson("/api/articles/{$loose->id}/sub-items", $row)->assertUnprocessable();
        $this->putJson('/api/articles/'.Str::uuid()->toString().'/sub-items', $row)->assertNotFound();
        $this->postJson("/api/articles/{$loose->id}/sub-items/check", $row)->assertUnprocessable();
        $this->postJson($url.'/check', ['rows' => []])->assertUnprocessable();
        $elsewhere = $this->article('ELDERS', null, ['is_group' => true]);
        DB::table('articles')->where('id', $elsewhere->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->putJson("/api/articles/{$elsewhere->id}/sub-items", $row)->assertNotFound();
        $this->postJson("/api/articles/{$elsewhere->id}/sub-items/check", $row)->assertNotFound();
        $this->putJson($url, ['rows' => []])->assertUnprocessable();
        $this->putJson($url, ['rows' => [['id' => $loose->id, 'number' => '1']]])->assertUnprocessable();
        $this->putJson($url, ['rows' => [['id' => $sub->id, 'number' => str_repeat('1', 61)]]])->assertUnprocessable()->assertJsonValidationErrors('rows.0');
        $this->actingAs(User::factory()->withRights('artikelen.inzien')->create());
        $this->putJson($url, $row)->assertForbidden();
        $this->postJson($url.'/check', $row)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->putJson($url, $row)->assertUnauthorized();
        $this->postJson($url.'/check', $row)->assertUnauthorized();
    }
}
