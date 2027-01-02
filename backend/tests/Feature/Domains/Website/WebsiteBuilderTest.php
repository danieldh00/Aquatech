<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Builder\Blocks;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\PageLayout;
use App\Domains\Website\Models\SiteFile;
use App\Domains\Website\Pages\PageCache;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** A page of the website in the page builder of the Hub (Melding: TAK-0635). */
final class WebsiteBuilderTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string API = 'http://localhost/api/website/builder';

    private const array TEXT = ['type' => 'text', 'html' => '<p>Nieuwe tekst</p>'];

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $this->id = $this->pageId('about');
    }

    public function test_the_screen_starts_with_the_page_as_it_is(): void
    {
        $this->getJson(self::API."/{$this->id}")->assertOk()
            ->assertJsonPath('address', '/over-ons')->assertJsonPath('is_draft', false)
            ->assertJsonPath('state.version', null)->assertJsonPath('state.live', false)
            ->assertJsonPath('state.blocks.0.type', 'banner')->assertJsonPath('state.blocks.1.type', 'photo-text')
            ->assertJsonPath('pages.0.address', '/')->assertJsonCount(4, 'footer.services')
            ->assertJsonStructure(['lists' => ['services' => [['title']]], 'styles' => [0]]);
        $this->getJson(self::API.'/'.Str::uuid())->assertNotFound();
        $proof = Page::query()->create(['name' => 'google-site-verification=abc']);
        $this->getJson(self::API."/{$proof->id}")->assertNotFound();
        $this->assertSame(0, PageLayout::query()->count());
    }

    public function test_only_who_may_manage_the_website_gets_in(): void
    {
        $roles = ['none' => [], 'viewer' => ['website.inzien'], 'editor' => ['website.bewerken']];
        $status = [
            'none' => [403, 403, 403, 403, 403], 'viewer' => [200, 403, 403, 403, 403], 'editor' => [200, 200, 403, 403, 200],
        ];
        foreach ($roles as $name => $rights) {
            $this->actingAs(User::factory()->withRole('installateur')->create(['right_changes' => ['added' => $rights, 'removed' => []]]));
            $answers = [
                $this->getJson(self::API."/{$this->id}"), $this->save([self::TEXT]), $this->postJson(self::API."/{$this->id}/publish"),
                $this->postJson(self::API."/{$this->id}/off"), $this->postJson(self::API."/{$this->id}/discard"),
            ];
            $this->assertSame($status[$name], array_map(static fn (TestResponse $answer): int => $answer->getStatusCode(), $answers), $name);
        }
        $this->app->make('auth')->forgetGuards();
        $this->getJson(self::API."/{$this->id}")->assertUnauthorized();
        $this->save([self::TEXT])->assertUnauthorized();
    }

    public function test_the_audit_log_gets_the_start_of_a_draft_and_what_visitors_get(): void
    {
        $version = $this->save([self::TEXT])->json('version');
        $version = $this->save([['type' => 'usps']], $version)->json('version');
        $this->act('publish', $version)->assertOk();
        $this->assertSame(['website.page_draft', 'website.page_published'], DB::table('audit_log')->where('event', 'like', 'website.%')->orderBy('occurred_at')->pluck('event')->all());
    }

    public function test_a_draft_is_not_live_until_it_is_published(): void
    {
        PageCache::store()->forever('mark', 'kept');
        $version = $this->save([self::TEXT])->assertOk()->assertJson(['has_draft' => true, 'live' => false])->json('version');
        $this->assertSame('kept', PageCache::store()->get('mark'), 'a draft must not clear the page cache');
        $this->get('/over-ons')->assertInertia(static fn (AssertableInertia $page) => $page->component('AboutPage'));

        $version = $this->act('publish', $version)->assertOk()->assertJson(['has_draft' => false, 'live' => true, 'can_revert' => false])->json('version');
        $this->assertNull(PageCache::store()->get('mark'));
        $this->get('/over-ons')->assertInertia(static fn (AssertableInertia $page) => $page->component('BuiltPage')
            ->has('blocks', 1)->where('blocks.0.html.html', '<p>Nieuwe tekst</p>')->has('seo.title')->has('footer.services', 4));

        // A second version, and back.
        $version = $this->save([['type' => 'text', 'html' => '<p>Tweede</p>']], $version)->json('version');
        $version = $this->act('publish', $version)->assertJson(['can_revert' => true])->json('version');
        $version = $this->act('revert', $version)->assertOk()->assertJsonPath('blocks.0.html', '<p>Nieuwe tekst</p>')->json('version');
        $this->get('/over-ons')->assertInertia(static fn (AssertableInertia $page) => $page->where('blocks.0.html.html', '<p>Nieuwe tekst</p>'));

        // To the ordinary page, and on again.
        $version = $this->act('off', $version)->assertOk()->assertJson(['live' => false])->json('version');
        $this->get('/over-ons')->assertInertia(static fn (AssertableInertia $page) => $page->component('AboutPage'));
        $this->act('publish', $version)->assertOk();
        $this->get('/over-ons')->assertInertia(static fn (AssertableInertia $page) => $page->component('BuiltPage'));
    }

    public function test_throwing_a_draft_away(): void
    {
        $version = $this->save([self::TEXT])->json('version');
        $this->act('discard', $version)->assertOk()->assertJson(['version' => null, 'has_draft' => false])->assertJsonPath('blocks.0.type', 'banner');
        $this->assertSame(0, PageLayout::query()->count());
        foreach (['discard', 'publish', 'revert', 'off'] as $action) {
            $this->act($action, null)->assertStatus(422)->assertJson(['code' => 'nothing']);
        }
    }

    public function test_the_same_blocks_as_the_published_ones_are_no_draft(): void
    {
        $version = $this->save([self::TEXT])->json('version');
        $version = $this->act('publish', $version)->json('version');
        $this->save([self::TEXT], $version)->assertJson(['has_draft' => false]);
    }

    public function test_a_page_without_blocks_is_not_published(): void
    {
        $version = $this->save([])->assertOk()->assertJson(['has_draft' => true])->json('version');
        $this->act('publish', $version)->assertStatus(422);
    }

    public function test_somebody_else_was_first(): void
    {
        $version = $this->save([self::TEXT])->json('version');
        $this->save([self::TEXT], null)->assertConflict()->assertJson(['code' => 'changed_elsewhere']);
        $newer = $this->save([['type' => 'usps']], $version)->assertOk()->json('version');
        $this->assertGreaterThan($version, $newer);
        $this->save([self::TEXT], $version)->assertConflict();
        foreach (['publish', 'discard', 'revert', 'off'] as $action) {
            $this->act($action, $version)->assertConflict();
        }
        $this->getJson(self::API."/{$this->id}/state")->assertOk()->assertJsonPath('blocks.0.type', 'usps');
        // Without a version: over it, on purpose.
        $this->putJson(self::API."/{$this->id}", ['blocks' => [self::TEXT]])->assertOk();
    }

    /** What somebody with a stolen session, or a text copied from another site, could try. */
    public function test_nothing_that_runs_gets_on_the_page(): void
    {
        $bad = [
            '<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '<p onclick="alert(1)">a</p>', '<a href="javascript:alert(1)">a</a>',
            "<a href=\"java\nscript:alert(1)\">a</a>", '<a href="&#106;avascript:alert(1)">a</a>', '<a href=" javascript:alert(1)">a</a>',
            '<a href="data:text/html,<script>alert(1)</script>">a</a>', '<a href="vbscript:x">a</a>', '<a href="//evil.example">a</a>',
            '<a href="/\\evil.example">a</a>', '<svg onload=alert(1)><animate onbegin=alert(1)>', '<math><mtext><style><img src=x onerror=alert(1)></style></mtext></math>',
            '<iframe srcdoc="<script>alert(1)</script>"></iframe>', '<p style="background:url(https://evil.example/x)">a</p>',
            '<p style="background:u\\72l(//evil.example)">a</p>', '<p style="position:fixed;top:0">a</p>', '<style>*{display:none}</style>',
            '<form action="https://evil.example"><input name=a></form>', '<meta http-equiv=refresh content=0>', '<base href="//evil.example">',
            '<img src="data:image/svg+xml;base64,PHN2Zz4=">', '<img src="https://evil.example/x.png">', '<img src="/storage/images/../../login">',
            '<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>', '<template><script>alert(1)</script></template>',
            '<textarea><img title="</textarea><img src=x onerror=alert(1)>"></textarea>', '<!--><img src=x onerror=alert(1)>-->', '<a href="/x" title="&quot; onmouseover=&quot;alert(1)">a</a>',
        ];
        $blocks = [['type' => 'text', 'html' => implode('', $bad)]];
        foreach ($bad as $html) {
            $blocks[] = ['type' => 'text', 'html' => $html];
        }
        $blocks[] = ['type' => 'intro', 'title' => implode('', $bad), 'html' => implode('', $bad)];
        $blocks[] = ['type' => 'cta', 'title' => '<script>alert(1)</script>', 'button' => 'x', 'link' => 'javascript:alert(1)'];
        $blocks[] = ['type' => 'image', 'image' => "images/a.jpg') no-repeat, url('//evil.example", 'link' => '//evil.example'];
        $version = $this->save($blocks)->assertOk()->json('version');
        $this->act('publish', $version)->assertOk();

        $layout = PageLayout::query()->firstOrFail()->published ?? [];
        $html = '';
        foreach ($layout as $block) {
            foreach (in_array($block['type'], ['text', 'intro'], true) ? ['title', 'html'] : [] as $field) {
                $html .= is_string($block[$field] ?? null) ? $block[$field] : '';
            }
        }
        // Every tag that is left, without the texts in its attributes.
        preg_match_all('/<[^>]*>/', $html, $tags);
        $left = (string) preg_replace('/ title="[^"]*"/', '', implode("\n", $tags[0]));
        $this->assertDoesNotMatchRegularExpression('/<(?!\/?(?:p|a|img|span)\b)|\son\w+=|script|evil|url\(|position|svg|login/i', $left);
        $this->assertStringContainsString('&quot; onmouseover=', $html);
        $cta = array_find($layout, static fn (array $block): bool => $block['type'] === 'cta');
        $this->assertSame('', $cta['link'] ?? null);
        $image = array_find($layout, static fn (array $block): bool => $block['type'] === 'image');
        $this->assertSame(['', ''], [$image['image'] ?? null, $image['link'] ?? null]);
        // In the document of a visitor: the data of the page is in it, and must not end that part.
        $document = $this->get('/over-ons')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert', (string) $document);
    }

    public function test_unknown_things_are_dropped(): void
    {
        $this->save([
            ['type' => 'nieuw', 'html' => 'x'], 'tekst', null, ['html' => 'x'], ['type' => ['text']],
            ['type' => 'usps', 'extra' => 1], ['type' => 'usps'],
            ['type' => 'columns', 'items' => [['title' => ['a'], 'text' => "een\0twee\x07"], 'x', ...array_fill(0, 9, ['title' => 'k'])], 'look' => ['bg' => 'rood', 'space' => 'ruim', 'pc' => 0, 'phone' => false]],
            ['type' => 'split', 'side' => 'boven', 'title' => str_repeat('a', 500)],
        ])->assertOk();
        $blocks = Blocks::clean(PageLayout::query()->firstOrFail()->draft ?? []);
        $this->assertSame(['usps', 'columns', 'split'], array_column($blocks, 'type'));
        $this->assertSame(['type' => 'usps'], $blocks[0]);
        $this->assertSame(['space' => 'ruim', 'phone' => false], $blocks[1]['look'] ?? null);
        $this->assertSame(['title' => '', 'text' => 'eentwee'], data_get($blocks, '1.items.0'));
        $this->assertCount(3, (array) data_get($blocks, '1.items'));
        $this->assertSame('rechts', $blocks[2]['side'] ?? null);
        $this->assertSame(200, strlen(Blocks::text($blocks[2]['title'] ?? null, 1000)));
    }

    public function test_too_much_is_refused_without_breaking(): void
    {
        $this->save(array_fill(0, 41, self::TEXT))->assertStatus(422)->assertJson(['code' => 'too_many_blocks']);
        $long = ['type' => 'text', 'html' => '<p>'.str_repeat('a', 900_000).'</p>'];
        $this->save([$long])->assertOk();
        $this->putJson(self::API."/{$this->id}", ['blocks' => [$long, $long]])->assertStatus(413)->assertJson(['code' => 'too_large']);
        $this->putJson(self::API."/{$this->id}", ['blocks' => [$long, $long, $long]])->assertStatus(413);
        foreach (['tekst', null, 5] as $blocks) {
            $this->putJson(self::API."/{$this->id}", ['blocks' => $blocks])->assertStatus(422);
        }

        $began = hrtime(true);
        foreach (['<b>', '<p>', '<a href="/x">', '<ul><li>', '<blockquote>', '<b><p>'] as $tag) {
            $this->putJson(self::API."/{$this->id}", ['blocks' => [['type' => 'text', 'html' => str_repeat($tag, intdiv(9000, substr_count($tag, '<'))).'diep']]])->assertOk();
        }
        $this->putJson(self::API."/{$this->id}", ['blocks' => [['type' => 'text', 'html' => str_repeat('<b>', 20_000)]]])->assertStatus(413);
        $this->putJson(self::API."/{$this->id}", ['blocks' => [['type' => 'text', 'html' => '<p '.str_repeat('a ', 100_000).'>x</p>']]])->assertOk();
        $this->assertLessThan(20, (hrtime(true) - $began) / 1e9);
    }

    public function test_only_real_images_are_uploaded(): void
    {
        $path = $this->upload($this->file('Mijn tuin.png', $this->png()))->assertCreated()->json('path');
        $this->assertIsString($path);
        $this->assertMatchesRegularExpression(Blocks::IMAGE, $path);
        $this->getJson('http://localhost/api/website/images')->assertOk()->assertJsonPath('images.0', $path);
        $this->get("http://localhost/storage/{$path}")->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        foreach ([
            $this->file('x.jpg', '<?php echo 1;'), $this->file('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            $this->file('x.html', '<script>alert(1)</script>'), $this->file('groot.png', $this->png().str_repeat('a', 10_600_000)), 'tekst', null,
        ] as $file) {
            $this->upload($file)->assertStatus(422);
        }
        $this->assertSame(1, SiteFile::query()->count());
        for ($i = 0; $i < 60; $i++) {
            $last = $this->upload(null)->getStatusCode();
        }
        $this->assertSame(429, $last);
    }

    public function test_what_shows_to_visitors(): void
    {
        $this->publish([
            ['type' => 'cta'], ['type' => 'faq', 'title' => '', 'items' => [['question' => '', 'answer' => '']]], ['type' => 'text', 'html' => '<p>&nbsp;</p>'],
            ['type' => 'text', 'html' => '<p>a</p>', 'look' => ['pc' => false, 'phone' => false]],
            ['type' => 'gallery', 'items' => [['image' => ''], ['image' => 'images/tuin (1).jpg']]],
            ['type' => 'services'],
        ]);
        $this->get('/over-ons')->assertInertia(static fn (AssertableInertia $page) => $page->has('blocks', 2)
            ->where('blocks.0.items', [['image' => '/storage/images/tuin (1).jpg', 'alt' => '']])->where('blocks.1.type', 'services')->has('blocks.1.list', 4));
    }

    public function test_search_engines_still_hear_what_the_page_is(): void
    {
        $this->id = $this->pageId('contact');
        $before = $this->jsonLd('/contact');
        $this->assertStringContainsString('OpeningHoursSpecification', $before);
        $this->publish($this->blocks());
        $this->assertSame($before, $this->jsonLd('/contact'));
        // Only what is on the page.
        $this->publish([self::TEXT]);
        $this->assertStringNotContainsString('OpeningHoursSpecification', $this->jsonLd('/contact'));
    }

    /** The settings panel in the browser must know the same blocks, fields and limits. */
    public function test_the_editor_knows_the_same_blocks(): void
    {
        $code = (string) file_get_contents(base_path('../frontend/src/views/website/builder/site-blocks.ts'));
        foreach (array_keys(Blocks::KINDS) as $kind) {
            $this->assertMatchesRegularExpression("/^  '?{$kind}'?: \{$/m", $code, $kind);
        }
        $this->assertSame(count(Blocks::KINDS), preg_match_all('/^    group: /m', $code));
        $this->assertSame(count(Blocks::ONCE), preg_match_all('/^    once: true,$/m', $code));
        $this->assertSame(count(Blocks::WITH_BACKGROUND), preg_match_all('/^    band: true,$/m', $code));
        $this->assertStringContainsString('MAX_BLOCKS = '.Blocks::MAX_BLOCKS, (string) file_get_contents(base_path('../frontend/src/page-builder/blocks.ts')));
    }

    /** A real image of one pixel. */
    private function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
    }

    /** Not a fake of Laravel: that one tells the kind of file by its name. */
    private function file(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, test: true);
    }

    /** @return TestResponse<Response> */
    private function upload(mixed $photo): TestResponse
    {
        return $this->post('http://localhost/api/website/images', ['photo' => $photo], ['Accept' => 'application/json']);
    }

    /** @return list<mixed> */
    private function blocks(): array
    {
        return array_values((array) $this->getJson(self::API."/{$this->id}/state")->json('blocks'));
    }

    /** @param  list<mixed>  $blocks */
    private function publish(array $blocks): void
    {
        $this->putJson(self::API."/{$this->id}", ['blocks' => $blocks])->assertOk();
        $this->postJson(self::API."/{$this->id}/publish")->assertOk();
    }

    /**
     * @param  list<mixed>  $blocks
     * @return TestResponse<Response>
     */
    private function save(array $blocks, mixed $seen = null): TestResponse
    {
        return $this->putJson(self::API."/{$this->id}", ['blocks' => $blocks, 'seen' => $seen]);
    }

    /** @return TestResponse<Response> */
    private function act(string $action, mixed $seen): TestResponse
    {
        return $this->postJson(self::API."/{$this->id}/{$action}", ['seen' => $seen]);
    }

    private function jsonLd(string $address): string
    {
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', (string) $this->get($address)->assertOk()->getContent(), $found);

        return $found[1] ?? '';
    }

    private function pageId(string $name): string
    {
        return Page::query()->where('name', $name)->firstOrFail()->id;
    }
}
