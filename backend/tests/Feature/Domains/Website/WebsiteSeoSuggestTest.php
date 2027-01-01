<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Settings\AiModels;
use App\Domains\Settings\Settings;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\Service;
use App\Domains\Website\Models\SiteFile;
use App\Domains\Website\Settings\WebsiteSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** Proposals of AI for the SEO tips and the alt texts of the website (Melding: TAK-0635). */
final class WebsiteSeoSuggestTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string API = 'http://localhost/api/website/seo';

    private const string KEY = 'sk-ant-api03-test_sleutel-1';

    private const string PIXEL = 'iVBORw0KGgo=';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->admin()->create(['email' => 'beheer@example.com']));
    }

    public function test_a_proposal_from_the_content_of_the_page_only(): void
    {
        $this->useKey();
        $page = $this->page(['meta_title' => null, 'text1' => '<p>Wij boren bronnen.</p><img src="data:image/png;base64,'.self::PIXEL.'">']);
        $this->answer(['title' => " <b>Over ons</b>\n bedrijf ", 'description' => 'Wie wij zijn en hoe wij bronnen boren.', 'alts' => ['Een boorwagen', 'te veel'], 'questions' => ['Niet gevraagd?']]);

        $this->ask($page)->assertOk()->assertExactJson([
            'title' => 'Over ons bedrijf',
            'description' => 'Wie wij zijn en hoe wij bronnen boren.',
            'alts' => [['place' => 'Tekst 1', 'number' => 1, 'text' => 'Een boorwagen']],
            'questions' => [],
            'dropped' => false,
        ]);
        $this->assertDatabaseHas('site_pages', ['id' => $page->id, 'meta_title' => null, 'meta_description' => null]);
        $this->assertDatabaseHas('ai_usage', ['feature' => 'website_voorstel', 'input_tokens' => 12]);

        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->hasHeader('x-api-key', self::KEY)
            && $request['model'] === AiModels::DEFAULT
            && str_contains($request->body(), 'Wij boren bronnen.')
            && substr_count($request->body(), self::PIXEL) === 1
            && ! str_contains($request->body(), 'beheer@example.com'));
    }

    public function test_the_key_that_came_from_the_old_website_works_until_the_hub_has_one(): void
    {
        $page = $this->page();
        app(WebsiteSettings::class)->save([WebsiteSettings::AI_KEY => 'sk-ant-van-de-website']);
        $this->answer(['title' => '', 'description' => 'Een omschrijving.', 'alts' => [], 'questions' => []]);
        $this->ask($page)->assertOk();
        $this->useKey();
        $this->ask($page, again: true)->assertOk();
        foreach (['sk-ant-van-de-website', self::KEY] as $key) {
            Http::assertSent(static fn (Request $request): bool => $request->hasHeader('x-api-key', $key));
        }
    }

    public function test_the_same_content_is_asked_once_until_the_user_wants_another(): void
    {
        $this->useKey();
        $page = $this->page();
        $this->answer(['title' => '', 'description' => 'Eerste.', 'alts' => [], 'questions' => []]);
        $this->ask($page)->assertJsonPath('description', 'Eerste.');
        $this->ask($page)->assertOk();
        Http::assertSentCount(1);
        $this->ask($page, again: true)->assertOk();
        Http::assertSentCount(2);
        $page->update(['text1' => 'Een andere tekst.']);
        $this->ask($page)->assertOk();
        Http::assertSentCount(3);
    }

    #[TestWith(['Al 37 jaar uw bronboorder.'])]
    #[TestWith(['Kijk op www.example.com voor meer.'])]
    public function test_an_invented_number_or_an_address_is_dropped(string $text): void
    {
        $this->useKey();
        $this->answer(['title' => '', 'description' => $text, 'alts' => [], 'questions' => []]);
        $this->ask($this->page(['text1' => 'Wij boren bronnen.']))->assertJsonPath('description', '')->assertJsonPath('dropped', true);
    }

    #[TestWith([401, 'end_turn', 'API-sleutel wordt geweigerd'])]
    #[TestWith([429, 'end_turn', 'even overbelast'])]
    #[TestWith([529, 'end_turn', 'fout (529)'])]
    #[TestWith([200, 'refusal', 'geen bruikbaar voorstel'])]
    #[TestWith([200, 'max_tokens', 'geen bruikbaar voorstel'])]
    public function test_a_failure_says_what_is_wrong(int $status, string $stop, string $message): void
    {
        $this->useKey();
        $this->answer(['title' => '', 'description' => 'x', 'alts' => [], 'questions' => []], $status, $stop);
        $this->assertRefused($message, $this->ask($this->page()));
    }

    public function test_when_there_is_nothing_to_ask(): void
    {
        $page = $this->page();
        $this->assertRefused('nog geen API-sleutel', $this->ask($page));
        $this->useKey();
        $this->assertRefused('bestaat niet meer', $this->postJson(self::API.'/suggest/paginas/0193a1c2-7d4e-7f00-8a00-0000000f0201'));
        $this->postJson(self::API."/suggest/reviews/{$page->id}")->assertNotFound();
        $this->setting('aiEnabled', false);
        $this->assertRefused('AI staat uit', $this->ask($page));
        $this->setting('aiEnabled', true);
        $this->setting('aiDailyLimit', 0);
        $this->assertRefused('dagelijkse maximum', $this->ask($page));
        Http::assertNothingSent();
    }

    public function test_the_form_offers_a_proposal_only_where_ai_can_help(): void
    {
        $page = $this->page();
        $form = "http://localhost/api/website/content/paginas/{$page->id}";
        $this->getJson($form)->assertJsonPath('seo.ai', false);
        $this->useKey();
        $this->getJson($form)->assertJsonPath('seo.ai', true);
        $page->update(['meta_description' => str_repeat('Over ons bedrijf. ', 5)]);
        $this->getJson($form)->assertJsonPath('seo.ai', null);

        // The title of a service is its heading too: no proposal for it.
        $service = Service::query()->firstOrFail();
        $service->update(['title' => str_repeat('lang ', 14), 'meta_description' => null]);
        $this->answer(['title' => 'Nieuwe titel', 'description' => 'Een omschrijving.', 'alts' => [], 'questions' => []]);
        $this->postJson(self::API."/suggest/diensten/{$service->id}")->assertJsonPath('title', '')->assertJsonPath('description', 'Een omschrijving.');
    }

    public function test_a_proposal_for_the_alt_text_of_one_photo(): void
    {
        $path = 'images/1767100000_pomp.png';
        SiteFile::query()->create(['path' => $path, 'mime' => 'image/png', 'size_bytes' => 8, 'content_hash' => 'x', 'data' => self::PIXEL]);
        $page = $this->page(['text1' => '<p>Wij boren bronnen.</p>', 'text2' => '<img src="/storage/images/ander.png"><img src="/storage/'.$path.'">']);
        $ask = fn (string $photo, bool $again = false): TestResponse => $this->postJson(self::API."/alt/paginas/{$page->id}", ['path' => $photo, 'again' => $again]);
        $this->getJson('http://localhost/api/website/photos')->assertJsonPath('ai', false);
        $this->assertRefused('nog geen API-sleutel', $ask($path));

        $this->useKey();
        $this->getJson('http://localhost/api/website/photos')->assertJsonPath('ai', true);
        $this->answer(['title' => 'Niet gevraagd', 'description' => '', 'alts' => [" Een <b>pomp</b>\n in een put "], 'questions' => []]);
        $ask($path)->assertOk()->assertExactJson(['alt' => 'Een pomp in een put']);
        $ask($path)->assertOk();
        Http::assertSentCount(1);
        $ask($path, true)->assertOk();
        Http::assertSentCount(2);
        Http::assertSent(static fn (Request $request): bool => substr_count($request->body(), '"type":"image"') === 1 && str_contains($request->body(), 'Wij boren bronnen.'));
        // Nothing is saved.
        $this->assertStringNotContainsString('alt=', $page->refresh()->text2 ?? '');

        $this->assertRefused('niet geschikt', $ask('images/ander.png'));
        $this->assertRefused('staat niet meer in een tekst', $ask('images/elders.png'));
        $ask('../.env')->assertJsonValidationErrors('path');
        Http::assertSentCount(2);
    }

    public function test_one_question_at_a_time_so_that_the_hub_keeps_its_workers(): void
    {
        $this->useKey();
        $page = $this->page();
        $inside = null;
        Http::fake(['api.anthropic.com/v1/messages' => function () use ($page, &$inside) {
            // Somebody else asks while the first answer is being written.
            $inside ??= $this->ask($page, again: true)->json('message');

            return Http::response(['stop_reason' => 'refusal', 'content' => []]);
        }]);
        $this->assertRefused('geen bruikbaar voorstel', $this->ask($page));
        $this->assertSame('Er wordt al een voorstel geschreven. Probeer het zo nog eens.', $inside);
        Http::assertSentCount(1);
        // Also after a failure the next one can start.
        $this->ask($page);
        Http::assertSentCount(2);
    }

    public function test_a_kept_proposal_cannot_be_asked_without_end_either(): void
    {
        $page = $this->page();
        foreach (range(1, 20) as $ignored) {
            $this->ask($page)->assertUnprocessable();
        }
        $this->ask($page)->assertTooManyRequests();
    }

    /** A route keeps its controller, and that the settings it read; in reality every request starts anew. */
    private function setting(string $name, mixed $value): void
    {
        app(Settings::class)->set($name, $value);
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $route->flushController();
        }
    }

    private function useKey(): void
    {
        $this->setting('anthropicApiKey', self::KEY);
    }

    /** @param  array<string, mixed>  $values */
    private function page(array $values = []): Page
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['meta_title' => 'Over ons', 'meta_description' => null, 'image3' => null, 'text1' => 'Een eigen tekst.', ...$values]);

        return $page;
    }

    /** @return TestResponse<Response> */
    private function ask(Page $page, bool $again = false): TestResponse
    {
        return $this->postJson(self::API."/suggest/paginas/{$page->id}", ['again' => $again]);
    }

    /** @param  TestResponse<Response>  $response */
    private function assertRefused(string $message, TestResponse $response): void
    {
        $response->assertUnprocessable()->assertJsonPath('code', 'no_suggestion');
        $this->assertStringContainsString($message, (string) json_encode($response->json('message'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** @param  array<string, mixed>  $answer */
    private function answer(array $answer, int $status = 200, string $stop = 'end_turn'): void
    {
        Http::fake(['api.anthropic.com/v1/messages' => Http::response([
            'stop_reason' => $stop,
            'usage' => ['input_tokens' => 12, 'output_tokens' => 3],
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => json_encode($answer)]],
        ], $status)]);
    }
}
