<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Changing the code of an existing article (Melding: TAK-0083).
 */
final class ChangeArticleCodeTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private function loose(string $code): string
    {
        return $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => $code, 'name' => 'Knie'])));
    }

    private function quoteWithLine(string $articleId, string $code, string $status): void
    {
        $quote = new Quote;
        $quote->forceFill(['number' => 'OF-'.$status, 'status' => $status, 'title' => 'Tuin', 'customer' => ['name' => 'X'], 'customer_name' => 'X', 'vat_breakdown' => [], 'quote_date' => '2026-12-01', 'valid_until' => '2026-12-31'])->save();
        $line = new QuoteLine;
        $line->forceFill(['quote_id' => $quote->id, 'position' => 1, 'line_key' => 'a', 'section' => 'materiaal', 'article_id' => $articleId, 'code' => $code, 'description' => 'Knie', 'quantity_hundredths' => 100, 'unit_price_cents' => 100, 'amount_cents' => 100, 'vat_rate' => 21])->save();
    }

    public function test_guest_401_and_non_admin_403(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson("/api/articles/{$id}/change-code", ['code' => 'X'])->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->loose('GAST-1');
        $this->actingAs(User::factory()->withRights('artikelen.bewerken', 'artikelen.prijzen')->create());
        $this->postJson("/api/articles/{$id}/change-code", ['code' => 'X'])->assertForbidden();
    }

    public function test_admin_changes_the_code_and_the_old_one_stays_findable(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->loose('OUD-1');
        $this->quoteWithLine($id, 'OUD-1', Quote::DRAFT);
        $this->quoteWithLine($id, 'OUD-1', Quote::SENT);

        $response = $this->postJson("/api/articles/{$id}/change-code", ['code' => 'NIEUW.1'])->assertOk();
        $response->assertJsonPath('code', 'NIEUW.1')->assertJsonPath('aliases.0.alias', 'OUD-1');
        $this->assertNotNull($response->json('aliases.0.created_at'));

        // The concept quote follows; the sent one keeps what was sent.
        $this->assertSame(1, QuoteLine::query()->where('code', 'NIEUW.1')->count());
        $this->assertSame(1, QuoteLine::query()->where('code', 'OUD-1')->count());
        $this->assertSame($id, Article::query()->where('code', 'NIEUW.1')->value('id'));

        $found = $this->getJson('/api/articles?search=OUD-1')->assertOk()->json('data');
        $this->assertIsArray($found);
        $this->assertSame([$id], array_column($found, 'id'));
    }

    public function test_a_code_in_use_as_code_or_old_number_is_refused_and_nothing_changes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->loose('A-1');
        $second = $this->loose('A-2');
        $this->postJson("/api/articles/{$second}/change-code", ['code' => 'A-3'])->assertOk();

        $this->postJson("/api/articles/{$first}/change-code", ['code' => 'a-2'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson("/api/articles/{$first}/change-code", ['code' => 'A-1'])->assertUnprocessable();
        $this->postJson("/api/articles/{$first}/change-code", ['code' => 'bad code!'])->assertUnprocessable();
        $this->assertSame('A-1', Article::query()->whereKey($first)->value('code'));
    }

    public function test_an_unknown_article_is_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/articles/'.Str::uuid7().'/change-code', ['code' => 'ZZ-1'])->assertNotFound();
    }
}
