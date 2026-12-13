<?php

namespace Tests\Feature\Domains\Articles;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The manual "Past bij" list of an article and its module switch.
 */
final class ArticleRelatedTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    public function test_the_list_is_replaced_in_the_chosen_order(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'B-2'])));
        $second = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'C-3'])));

        $this->putJson("/api/articles/{$article}/related", ['related' => [$second, $first]])->assertOk()
            ->assertJsonPath('related.0.code', 'C-3')->assertJsonPath('related.1.code', 'B-2')->assertJsonPath('max', 8);
        $this->getJson("/api/articles/{$article}/related")->assertOk()->assertJsonCount(2, 'related');
        $this->putJson("/api/articles/{$article}/related", ['related' => []])->assertOk()->assertJsonCount(0, 'related');
    }

    public function test_invalid_lists_are_refused(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $other = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'B-2'])));

        $this->putJson("/api/articles/{$article}/related", [])->assertUnprocessable()->assertJsonValidationErrors('related');
        $this->putJson("/api/articles/{$article}/related", ['related' => [$article]])->assertUnprocessable()->assertJsonValidationErrors('related');
        $this->putJson("/api/articles/{$article}/related", ['related' => [$other, $other]])->assertUnprocessable()->assertJsonValidationErrors('related.1');
        $this->putJson("/api/articles/{$article}/related", ['related' => ['3b1f0c2e-0000-4000-8000-000000000000']])->assertUnprocessable()->assertJsonValidationErrors('related');
        $this->putJson("/api/articles/{$article}/related", ['related' => array_fill(0, 9, $other)])->assertUnprocessable();
    }

    public function test_rights_and_module_switch(): void
    {
        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson('/api/articles/3b1f0c2e-0000-4000-8000-000000000000/related')->assertForbidden();
        $this->putJson('/api/articles/3b1f0c2e-0000-4000-8000-000000000000/related', ['related' => []])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $this->putJson('/api/admin/modules', ['flags' => ['gerelateerde-artikelen' => false]])->assertOk();
        $this->getJson("/api/articles/{$article}/related")->assertOk();
        $this->putJson("/api/articles/{$article}/related", ['related' => []])->assertStatus(409)->assertJsonPath('code', 'module_off');
    }

    public function test_an_unknown_article_is_not_found(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $missing = '3b1f0c2e-0000-4000-8000-000000000000';

        $this->getJson("/api/articles/{$missing}/related")->assertNotFound();
        $this->putJson("/api/articles/{$missing}/related", ['related' => []])->assertNotFound();
    }
}
