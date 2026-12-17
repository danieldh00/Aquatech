<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The option value of a sub-article is editable in place and a new sub-article takes over the picture and the webshop
 * text of its group (Melding: TAK-0157, TAK-0159).
 */
final class SubValueTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @return array{group: string, first: Article, second: Article} */
    private function groupWithTwo(): array
    {
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'WC-651', 'name' => 'Stroomkabel']), 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['Maat Stroomkabel 4 x 1,5 - 10', '4 x 1,5 x 30 meter']]]]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => 'Maat Stroomkabel 4 x 1,5 - 10'], 'code' => 'WC-6488'])->assertCreated();
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '4 x 1,5 x 30 meter'], 'code' => 'WC-6515'])->assertCreated();

        return ['group' => $group, 'first' => Article::query()->where('code', 'WC-6488')->firstOrFail(), 'second' => Article::query()->where('code', 'WC-6515')->firstOrFail()];
    }

    public function test_the_value_changes_in_place_and_the_group_list_follows(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['group' => $group, 'first' => $first] = $this->groupWithTwo();

        $this->putJson("/api/articles/{$first->id}/sub-value", ['value' => '10 meter'])->assertOk()->assertJsonPath('id', $group);

        $this->assertSame(['Maat' => '10 meter'], $first->refresh()->sub_values);
        $options = Article::query()->findOrFail($group)->options;
        $values = $options[0]['values'];
        sort($values);
        $this->assertSame(['10 meter', '4 x 1,5 x 30 meter'], $values);
    }

    public function test_a_case_only_edit_replaces_the_old_spelling(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['group' => $group, 'second' => $second] = $this->groupWithTwo();

        $this->putJson("/api/articles/{$second->id}/sub-value", ['value' => '4 X 1,5 X 30 METER'])->assertOk();

        $values = Article::query()->findOrFail($group)->options[0]['values'];
        $this->assertNotContains('4 x 1,5 x 30 meter', $values);
        $this->assertContains('4 X 1,5 X 30 METER', $values);
    }

    public function test_an_empty_too_long_or_double_value_is_refused_in_dutch(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['first' => $first] = $this->groupWithTwo();

        $this->putJson("/api/articles/{$first->id}/sub-value", ['value' => '  '])->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->putJson("/api/articles/{$first->id}/sub-value", ['value' => str_repeat('x', 400)])->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->putJson("/api/articles/{$first->id}/sub-value", ['value' => '4 X 1,5 X 30 METER'])->assertUnprocessable()
            ->assertJsonPath('errors.value.0', 'Er is al een subartikel met deze waarde.');
        // The same value for itself is fine.
        $this->putJson("/api/articles/{$first->id}/sub-value", ['value' => 'Maat Stroomkabel 4 x 1,5 - 10'])->assertOk();
    }

    public function test_a_loose_article_has_no_option_value(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $loose = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'LOS-1'])));

        $this->putJson("/api/articles/{$loose}/sub-value", ['value' => '10 meter'])->assertUnprocessable()->assertJsonValidationErrors('article');
    }

    public function test_linking_without_an_option_name_uses_the_groups_own(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['group' => $group] = $this->groupWithTwo();
        $loose = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'LOS-2'])));

        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$loose], 'values' => [$loose => '50 meter']])->assertOk();

        $this->assertSame(['Maat' => '50 meter'], Article::query()->where('code', 'LOS-2')->firstOrFail()->sub_values);
    }

    public function test_a_new_sub_article_takes_over_picture_and_text_as_independent_copies(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['group' => $group] = $this->groupWithTwo();
        $groupRow = Article::query()->findOrFail($group);
        $groupRow->forceFill(['description' => '<p>Tekst</p>'])->save();
        $image = new ArticleImage;
        $image->forceFill(['article_id' => $group, 'name' => 'kabel', 'mime' => 'image/png', 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'content_hash' => 'abc', 'data' => 'geheim'])->save();
        $terms = new ShopArticleTerms;
        $terms->forceFill(['article_id' => $group, 'published' => true, 'brand' => 'Franklin', 'seo_title' => 'Titel', 'seo_description' => 'Beschrijving', 'keywords' => 'kabel, stroom'])->save();

        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '60 meter'], 'code' => 'WC-6600'])->assertCreated();

        $new = Article::query()->where('code', 'WC-6600')->firstOrFail();
        $this->assertSame('<p>Tekst</p>', $new->description);
        $copy = ArticleImage::query()->where('article_id', $new->id)->firstOrFail();
        $this->assertSame('abc', $copy->content_hash);
        $this->assertSame('geheim', $copy->data);
        $newTerms = ShopArticleTerms::query()->where('article_id', $new->id)->firstOrFail();
        $this->assertSame(['Franklin', 'Titel', 'Beschrijving', 'kabel, stroom'], [$newTerms->brand, $newTerms->seo_title, $newTerms->seo_description, $newTerms->keywords]);
        $this->assertFalse($newTerms->published);

        // Independent: changing the copy leaves the group alone.
        $new->forceFill(['description' => 'Eigen'])->save();
        $copy->forceFill(['name' => 'eigen'])->save();
        $this->assertSame('<p>Tekst</p>', Article::query()->findOrFail($group)->description);
        $this->assertSame('kabel', ArticleImage::query()->where('article_id', $group)->firstOrFail()->name);
    }

    public function test_linking_fills_only_what_the_article_lacks(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['group' => $group] = $this->groupWithTwo();
        Article::query()->findOrFail($group)->forceFill(['description' => 'Groepstekst'])->save();
        $loose = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'LOS-3'])));
        $own = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'LOS-4'])));
        Article::query()->findOrFail($own)->forceFill(['description' => 'Eigen tekst'])->save();

        $this->postJson("/api/articles/{$group}/link-items", ['ids' => [$loose, $own], 'values' => [$loose => '70 meter', $own => '80 meter']])->assertOk();

        $this->assertSame('Groepstekst', Article::query()->findOrFail($loose)->description);
        $this->assertSame('Eigen tekst', Article::query()->findOrFail($own)->description);
    }
}
