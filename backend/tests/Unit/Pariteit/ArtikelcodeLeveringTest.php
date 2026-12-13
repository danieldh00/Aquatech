<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Articles\ArticleCode;
use App\Domains\Webshop\DeliveryTerms;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-type CodeResult array{code?: string, error?: string}
 * @phpstan-type DeliveryRule array{method: string, min_qty: int, max_qty: int|null}
 * @phpstan-type Golden array{article_code: array{threads: list<array{input: string, old: CodeResult}>, builds: list<array{input: array{brand: string, kind: string, diameter: string, thread: string}, old: CodeResult}>, parses: list<array{input: string, old: array{brand: string, kind: string, diameter: string, thread: string}|null}>, sort: array{input: list<string>, old: list<string>}}, delivery: list<array{input: array{lines: list<array{qty: int, rules: list<DeliveryRule>}>}, old: array{blocked: list<string>}}>}
 *
 * Parity of the article-code rules and the delivery-method rules with the old app (hub/). The golden file holds the
 * outcome of the old JavaScript (scripts/omzetting/pariteit/artikelcode-levering.mjs). The delivery rules matter twice:
 * the Node shop still runs the old blockedMethods on the lines of the new API, and the API checks the chosen method
 * again with DeliveryTerms::blockedMethods, so a difference would let the shop offer a method the API refuses.
 *
 * Deliberate difference: a bare artikelgroep code (MERK.SOORT, no diameter) sorts after the sized codes in the new app
 * and before them in the old one; it only meets sub-article codes in a mixed list, never in a group.
 */
final class ArtikelcodeLeveringTest extends TestCase
{
    /**
     * @return Golden
     */
    private static function golden(): array
    {
        /** @var Golden $golden */
        $golden = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/artikelcode-levering.json'), true, 512, JSON_THROW_ON_ERROR);

        return $golden;
    }

    public function test_thread_codes_match_the_old_app(): void
    {
        foreach (self::golden()['article_code']['threads'] as $case) {
            $new = ArticleCode::threadCode($case['input']);
            $this->assertSame($case['old']['code'] ?? null, $new['code'] ?? null, 'thread '.json_encode($case['input']));
            $this->assertSame(isset($case['old']['error']), isset($new['error']), 'thread error '.json_encode($case['input']));
        }
    }

    public function test_built_codes_match_the_old_app(): void
    {
        foreach (self::golden()['article_code']['builds'] as $case) {
            $input = $case['input'];
            $new = ArticleCode::build($input['brand'], $input['kind'], $input['diameter'], $input['thread']);
            $this->assertSame($case['old']['code'] ?? null, $new['code'] ?? null, 'build '.json_encode($input));
            $this->assertSame(isset($case['old']['error']), isset($new['error']), 'build error '.json_encode($input));
        }
    }

    public function test_parsed_codes_match_the_old_app(): void
    {
        foreach (self::golden()['article_code']['parses'] as $case) {
            $this->assertSame($case['old'], ArticleCode::parse($case['input']), 'parse '.$case['input']);
        }
    }

    public function test_sub_article_order_matches_the_old_app(): void
    {
        $sort = self::golden()['article_code']['sort'];
        // Bare group codes (no diameter) are the one deliberate difference; see the class comment.
        $sized = static fn (string $code): bool => ArticleCode::parse($code) === null || ArticleCode::parse($code)['diameter'] !== '';
        $codes = array_values(array_filter($sort['input'], $sized));
        usort($codes, ArticleCode::compare(...));

        $this->assertSame(array_values(array_filter($sort['old'], $sized)), $codes);
    }

    public function test_blocked_delivery_methods_match_the_old_app(): void
    {
        foreach (self::golden()['delivery'] as $case) {
            $this->assertSame($case['old']['blocked'], DeliveryTerms::blockedMethods($case['input']['lines']), json_encode($case['input']) ?: '');
        }
    }
}
