<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The page editor saves by itself while someone is still typing: a draft keeps what is not finished, and neither the
 * shop nor the preview ever shows it (Melding: TAK-0533).
 */
final class ShopDraftKeepsUnfinishedTest extends TestCase
{
    use RefreshDatabase, WebshopOn;

    private const array QUESTIONS = ['type' => 'faq', 'title' => 'Vragen', 'items' => [
        ['question' => 'Hoe diep?', 'answer' => '<p>30 cm</p>'],
        ['question' => 'Nog zonder antwoord', 'answer' => ''],
    ]];

    public function test_a_page_draft_keeps_unfinished_blocks_and_the_shop_leaves_them_out(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $long = str_repeat('lang ', 60);
        $this->putJson('/api/webshop/content/pages/vragen', ['title' => 'Vragen '.$long, 'blocks' => [
            self::QUESTIONS,
            ['type' => 'image', 'image' => '', 'alt' => 'Sproeier in de tuin'],
            ['type' => 'text', 'html' => ''],
        ]])->assertOk()
            ->assertJsonPath('pages.0.draft.title', 'Vragen '.trim($long))
            ->assertJsonCount(3, 'pages.0.draft.blocks')
            ->assertJsonPath('pages.0.draft.blocks.0.items.1.question', 'Nog zonder antwoord')
            ->assertJsonPath('pages.0.draft.blocks.1.alt', 'Sproeier in de tuin');

        $this->assertShowsOneQuestion('preview', 'pages.0');
        $this->postJson('/api/webshop/content/pages/vragen/publish')->assertOk();
        $title = $this->assertShowsOneQuestion('published', 'pages.0')['title'] ?? null;
        $this->assertIsString($title);
        $this->assertLessThan(200, mb_strlen($title));
    }

    public function test_the_start_page_does_the_same(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/webshop/content/home', ['blocks' => [self::QUESTIONS, ['type' => 'hero', 'title' => '', 'image' => '']]])->assertOk()
            ->assertJsonCount(2, 'home.draft.blocks')->assertJsonCount(2, 'home.draft.blocks.0.items');
        $this->postJson('/api/webshop/content/home/publish')->assertOk();
        $this->assertShowsOneQuestion('published', 'home');
    }

    /**
     * The shop has one block on the page: the questions, with only the one that has an answer.
     *
     * @param  'preview'|'published'  $version
     * @return array<mixed> The page as the shop has it.
     */
    private function assertShowsOneQuestion(string $version, string $path): array
    {
        $content = app(ShopPublicContent::class);
        $page = data_get($version === 'preview' ? $content->preview() : $content->published(), $path);
        $this->assertIsArray($page);
        $this->assertSame(['faq'], array_column((array) $page['blocks'], 'type'));
        $this->assertCount(1, (array) data_get($page, 'blocks.0.items'));

        return $page;
    }
}
