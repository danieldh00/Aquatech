<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sub-article editing in the Subartikelen card: a new sub-article is told apart from its group (TAK-0323), the option
 * value is stored exactly as typed (TAK-0324) and the name can be changed in place (TAK-0325).
 */
final class SubItemEditTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @return array{group: string, sub: Article} */
    private function groupWithOne(): array
    {
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'WC-64', 'name' => 'Knie buitendraad']), 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['16 x 1/2']]]]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '16 x 1/2'], 'code' => 'WC-6400'])->assertCreated();

        return ['group' => $group, 'sub' => Article::query()->where('code', 'WC-6400')->firstOrFail()];
    }

    public function test_creating_a_sub_article_names_the_new_article_and_leaves_the_group_alone(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['group' => $group] = $this->groupWithOne();

        $response = $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '20 x 1/2'], 'code' => 'WC-6405'])->assertCreated();

        $sub = Article::query()->where('code', 'WC-6405')->firstOrFail();
        $response->assertJsonPath('id', $group)->assertJsonPath('created_id', $sub->id);
        $this->assertNotSame($group, $response->json('created_id'));
    }

    public function test_an_option_value_is_stored_exactly_as_typed(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['sub' => $sub] = $this->groupWithOne();

        foreach (['16 mm x 1/2', '1/2" x 16 mm', '16 x 1/2', '16 mm 1/2'] as $text) {
            $this->putJson("/api/articles/{$sub->id}/sub-value", ['value' => $text])->assertOk();
            $this->assertSame(['Maat' => $text], $sub->refresh()->sub_values);
            // Saving the same text again changes nothing.
            $this->putJson("/api/articles/{$sub->id}/sub-value", ['value' => $text])->assertOk();
            $this->assertSame(['Maat' => $text], $sub->refresh()->sub_values);
        }
    }

    public function test_a_new_sub_article_value_and_default_name_are_not_rewritten(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['group' => $group] = $this->groupWithOne();

        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '16 mm x 3/4'], 'code' => 'WC-6402'])->assertCreated();

        $sub = Article::query()->where('code', 'WC-6402')->firstOrFail();
        $this->assertSame(['Maat' => '16 mm x 3/4'], $sub->sub_values);
        $this->assertSame('Knie buitendraad 16 mm x 3/4', $sub->name);
    }

    public function test_the_name_changes_exactly_as_typed_and_nothing_else_does(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['group' => $group, 'sub' => $sub] = $this->groupWithOne();
        $before = $sub->only(['code', 'sub_values', 'sale_price_cents', 'sub_sort', 'archived_at']);

        $name = 'Unidelta PE knie buitendraad 1 1/4 " x 40 mm tyleen koppeling';
        $this->putJson("/api/articles/{$sub->id}/name", ['name' => "  {$name}  "])->assertOk()->assertJsonPath('id', $group)->assertJsonPath('sub_items.0.name', $name);

        $sub->refresh();
        $this->assertSame($name, $sub->name);
        $this->assertSame($before, $sub->only(['code', 'sub_values', 'sale_price_cents', 'sub_sort', 'archived_at']));
    }

    public function test_an_empty_or_too_long_name_is_refused_in_dutch_and_the_old_name_stays(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['sub' => $sub] = $this->groupWithOne();
        $old = $sub->name;

        $this->putJson("/api/articles/{$sub->id}/name", ['name' => '  '])->assertUnprocessable()->assertJsonPath('errors.name.0', 'Vul een naam in.');
        $this->putJson("/api/articles/{$sub->id}/name", ['name' => str_repeat('x', 201)])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->assertSame($old, $sub->refresh()->name);
    }

    public function test_renaming_needs_a_login_and_the_voorraad_right(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        ['sub' => $sub] = $this->groupWithOne();

        $this->app['auth']->forgetGuards();
        $this->putJson("/api/articles/{$sub->id}/name", ['name' => 'Nieuw'])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->putJson("/api/articles/{$sub->id}/name", ['name' => 'Nieuw'])->assertForbidden();
        $this->assertNotSame('Nieuw', $sub->refresh()->name);
    }
}
