<?php

namespace Tests\Unit\Domains\Webshop;

use App\Domains\Webshop\Content\ContentDefaults;
use App\Domains\Webshop\Content\ContentRefused;
use App\Domains\Webshop\Content\ContentSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The cleaning of webshop content (ADR 0138): the HTML whitelist, the blocks, the menu tree and pages, and the same
 * outcome as the old app (hub/) for the same input.
 */
final class ContentSanitizerTest extends TestCase
{
    private const string MEDIA = 'media:0193a1c2-7d4e-7f00-8a00-00000000a001';

    /**
     * @return array<string, array{string, string}>
     */
    public static function dangerousHtml(): array
    {
        return [
            'script' => ['<p>Hoi<script>alert(1)</script></p>', '<p>Hoi</p>'],
            'event handler' => ['<p onclick="alert(1)">Tekst</p>', '<p>Tekst</p>'],
            'javascript link' => ['<a href="javascript:alert(1)">klik</a>', 'klik'],
            'javascript link with spaces' => ['<a href=" java&#x0A;script:alert(1)">klik</a>', 'klik'],
            'data link' => ['<a href="data:text/html,<b>x</b>">x</a>', 'x&quot;&gt;x'],
            'style' => ['<style>p{}</style><p style="color:red">x</p>', '<p>x</p>'],
            'iframe' => ['<iframe src="https://evil.example"></iframe>ok', 'ok'],
            'svg' => ['<svg><script>alert(1)</script></svg>ok', 'ok'],
            'foreign image' => ['<img src="https://evil.example/x.png" onerror="alert(1)">', ''],
            'own image' => ['<img src="'.self::MEDIA.'" alt="Tuin &amp; pomp" onerror="x">', '<img src="'.self::MEDIA.'" alt="Tuin &amp; pomp">'],
            'unclosed' => ['<ul><li><strong>Vet', '<ul><li><strong>Vet</strong></li></ul>'],
            'aliases' => ['<h1>Kop</h1><b>vet</b><div>blok</div>', '<h2>Kop</h2><strong>vet</strong><p>blok</p>'],
            'entities stay escaped' => ['&lt;script&gt;alert(1)&lt;/script&gt;', '&lt;script&gt;alert(1)&lt;/script&gt;'],
            'stray bracket' => ['1 < 2', '1 &lt; 2'],
            'comment' => ['a<!-- <script>x</script> -->b', 'ab'],
            'quote in link' => ['<a href="https://x.example/?a=&quot;b">x</a>', 'x'],
            'good link' => ['<a href="https://aquatechshop.nl/x" target="_blank">x</a>', '<a href="https://aquatechshop.nl/x" rel="noopener noreferrer">x</a>'],
            'mail and phone' => ['<a href="mailto:info@aquatechshop.nl">m</a><a href="tel:+31612345678">t</a>', '<a href="mailto:info@aquatechshop.nl" rel="noopener noreferrer">m</a><a href="tel:+31612345678" rel="noopener noreferrer">t</a>'],
        ];
    }

    #[DataProvider('dangerousHtml')]
    public function test_html_keeps_only_the_whitelist(string $input, string $expected): void
    {
        $this->assertSame($expected, ContentSanitizer::html($input));
    }

    public function test_site_fills_missing_fields_and_drops_unsafe_values(): void
    {
        $site = ContentSanitizer::site([
            'notice' => ['enabled' => false, 'color' => 'hotpink', 'text' => "  Gesloten\x07 "],
            'hero' => ['image' => 'asset:../../etc/passwd', 'link' => 'javascript:alert(1)'],
            'banners' => ['items' => [['image' => self::MEDIA, 'title' => 'Pomp', 'link' => 'groep/pomp-techniek/'], ['image' => 'https://evil.example/x.png']]],
            'columns' => ['items' => [['title' => 'Uitverkoop'], ['title' => 'Nieuw', 'group' => 'onbekend', 'codes' => 'ab-1, <x>, AB-1']]],
            'contact' => ['email' => 'geen adres', 'phone' => '06 <b>123</b>'],
        ]);
        $defaults = ContentDefaults::site();

        $this->assertSame(['enabled' => false, 'color' => data_get($defaults, 'notice.color'), 'text' => 'Gesloten'], $site['notice']);
        $this->assertSame(data_get($defaults, 'hero.image'), data_get($site, 'hero.image'));
        $this->assertSame('', data_get($site, 'hero.link'));
        $this->assertSame([['image' => self::MEDIA, 'title' => 'Pomp', 'button' => '', 'link' => 'groep/pomp-techniek/']], data_get($site, 'banners.items'));
        $this->assertSame([['title' => 'Nieuw', 'group' => '', 'codes' => ['AB-1']]], data_get($site, 'columns.items'));
        $this->assertSame(data_get($defaults, 'contact.email'), data_get($site, 'contact.email'));
        $this->assertSame('06 123', data_get($site, 'contact.phone'));
        $this->assertSame($defaults['brands'], $site['brands'], 'a block that is not given keeps its base');
    }

    public function test_tree_keeps_slugs_unique_and_refuses_when_strict(): void
    {
        $roots = ContentSanitizer::tree([
            ['group' => 'beregening', 'name' => 'Beregening', 'slug' => 'beregening', 'children' => [
                ['name' => 'Sproeiers', 'slug' => 'sproeiers', 'hidden' => true, 'image' => 'https://evil.example/x.png'],
                ['name' => 'Sproeiers', 'slug' => 'sproeiers'],
                ['name' => 'Druppel & slang', 'slug' => 'Fout Slug!'],
            ]],
        ]);

        $this->assertCount(4, $roots, 'missing head categories come from the default tree');
        $this->assertSame('beregening', $roots[0]['group']);
        $this->assertSame(['sproeiers', 'sproeiers-2', 'druppel-en-slang'], data_get($roots, '0.children.*.slug'));
        $this->assertTrue(data_get($roots, '0.children.0.hidden'));
        $this->assertNull(data_get($roots, '0.children.0.image'));

        $this->expectException(ContentRefused::class);
        ContentSanitizer::tree([['group' => 'beregening', 'name' => 'Beregening', 'children' => [['name' => '']]]], null, strict: true);
    }

    public function test_page_checks_slug_title_and_blocks(): void
    {
        $page = ContentSanitizer::page('over-ons', [
            'title' => 'Over ons', 'order' => 2000, 'menu' => true,
            'blocks' => [
                ['type' => 'text', 'html' => '<p>Hoi<script>x</script></p>'],
                ['type' => 'faq', 'items' => [['question' => 'Leveren jullie?', 'answer' => "Ja.\n\n\n\nOveral."], ['question' => '', 'answer' => 'weg']]],
                ['type' => 'products', 'mode' => 'category', 'category' => 'sproeiers', 'limit' => 99],
                ['type' => 'cta', 'title' => 'Bel ons', 'button' => 'Bellen', 'link' => 'javascript:x'],
                ['type' => 'unknown'],
            ],
        ]);

        $this->assertSame(999, $page['order']);
        $this->assertTrue($page['menu']);
        $this->assertSame('<p>Hoi</p>', data_get($page, 'blocks.0.html'));
        $this->assertSame([['question' => 'Leveren jullie?', 'answer' => "Ja.\n\nOveral."]], data_get($page, 'blocks.1.items'));
        $this->assertSame(12, data_get($page, 'blocks.2.limit'));
        $this->assertSame(['type' => 'cta', 'title' => 'Bel ons', 'text' => '', 'button' => '', 'link' => ''], data_get($page, 'blocks.3'));
        $this->assertSame(4, count((array) data_get($page, 'blocks')));

        foreach ([['x', ['title' => 'T'], 'invalid_slug'], ['goede-pagina', ['title' => ' '], 'title_required'], ['goede-pagina', ['title' => 'T', 'blocks' => array_fill(0, 41, ['type' => 'text', 'html' => 'x'])], 'too_many_blocks']] as [$slug, $input, $reason]) {
            try {
                ContentSanitizer::page($slug, $input);
                $this->fail("{$reason} expected");
            } catch (ContentRefused $refused) {
                $this->assertSame($reason, $refused->reason);
            }
        }
    }

    public function test_page_keeps_article_fields_and_falls_back_for_old_pages(): void
    {
        $old = ContentSanitizer::page('verzenden', ['title' => 'Verzenden', 'footer' => false]);
        $this->assertSame('informatie', $old['type']);
        $this->assertSame('niet', $old['column']);
        $this->assertFalse($old['footer']);
        $this->assertSame('over-ons', ContentSanitizer::page('over-ons', ['title' => 'T'])['column']);

        $article = ContentSanitizer::page('druppelslang', [
            'title' => 'Druppelslang', 'type' => 'artikel', 'rubriek' => 'onzin', 'intro' => 'Kort', 'cover' => 'media:nope',
            'publishedOn' => '2026-02-30', 'codes' => ['ab.1', 'AB.1', '??'], 'categories' => 'Slangen, druppel-slang,druppel-slang', 'column' => 'kennisbank',
        ]);
        $this->assertSame('artikel', $article['type']);
        $this->assertSame('tips', $article['rubriek']);
        $this->assertSame('', $article['cover']);
        $this->assertSame('', $article['publishedOn']);
        $this->assertSame(['AB.1'], $article['codes']);
        $this->assertSame(['druppel-slang'], $article['categories']);
        $this->assertSame('kennisbank', $article['column']);
        $this->assertTrue($article['footer']);

        $landing = ContentSanitizer::page('hoveniers', ['title' => 'H', 'type' => 'landing', 'rubriek' => 'blog', 'publishedOn' => '2026-12-14']);
        $this->assertSame('niet', $landing['column']);
        $this->assertSame('', $landing['rubriek']);
        $this->assertSame('2026-12-14', $landing['publishedOn']);
    }

    public function test_html_gives_the_same_as_the_old_app(): void
    {
        $node = (new Process(['node', '--version']))->setTimeout(10);
        $script = base_path('../hub/backend/src/webshop/shop-content.js');
        if (! is_file($script) || $node->run() !== 0) {
            $this->markTestSkipped('Geen Node of geen oude app: vergelijking overgeslagen.');
        }
        $inputs = array_column(self::dangerousHtml(), 0);
        $inputs[] = '<p>Café &nbsp; "aanhalingstekens" & \'quotes\'</p><blockquote><em>citaat</em></blockquote><ol><li>één<br/>twee</li></ol>';
        $code = 'const c=require(process.argv[1]);const inputs=JSON.parse(require("fs").readFileSync(0,"utf8"));process.stdout.write(JSON.stringify(inputs.map(c.sanitizeHtml)));';
        $process = (new Process(['node', '-e', $code, $script]))->setInput((string) json_encode($inputs))->setTimeout(30);
        if ($process->run() !== 0) {
            $this->markTestSkipped('De oude app laadt niet zonder modules: '.$process->getErrorOutput());
        }
        $this->assertSame(json_decode($process->getOutput(), true), array_map(ContentSanitizer::html(...), $inputs));
    }
}
