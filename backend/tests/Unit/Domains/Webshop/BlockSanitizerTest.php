<?php

namespace Tests\Unit\Domains\Webshop;

use App\Domains\Webshop\Content\BlockSanitizer;
use App\Domains\Webshop\Content\ContentDefaults;
use App\Domains\Webshop\Content\ContentRefused;
use App\Domains\Webshop\Content\HomeBlocks;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The blocks of a page (ADR 0177): what each kind keeps, the look, the limits, and the old start page sections as blocks.
 */
final class BlockSanitizerTest extends TestCase
{
    private const string MEDIA = 'media:0193a1c2-7d4e-7f00-8a00-00000000a001';

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>|null}>
     */
    public static function blocks(): array
    {
        return [
            'unknown kind' => [['type' => 'script', 'html' => 'x'], null],
            'text without content' => [['type' => 'text', 'html' => '<script>x</script>'], null],
            'split keeps line breaks and only a safe link and picture' => [
                ['type' => 'split', 'title' => ' Kop ', 'text' => "een\ntwee", 'button' => 'Ga', 'link' => 'javascript:alert(1)', 'image' => 'https://evil.example/x.png', 'side' => 'boven', 'class' => 'x'],
                ['type' => 'split', 'title' => 'Kop', 'text' => "een\ntwee", 'button' => 'Ga', 'link' => '', 'image' => '', 'side' => 'rechts'],
            ],
            'split without texts' => [['type' => 'split', 'image' => self::MEDIA], null],
            'columns drop empty ones and stop at four' => [
                ['type' => 'columns', 'items' => [['title' => ''], ['title' => 'A', 'text' => '<b>1</b>'], ['title' => 'B'], ['text' => 'c'], ['title' => 'te veel']]],
                ['type' => 'columns', 'items' => [['title' => 'A', 'text' => '<b>1</b>'], ['title' => 'B', 'text' => ''], ['title' => '', 'text' => 'c']]],
            ],
            'hero' => [
                ['type' => 'hero', 'title' => 'Kop', 'image' => self::MEDIA, 'link' => 'groep/beregening/'],
                ['type' => 'hero', 'image' => self::MEDIA, 'title' => 'Kop', 'text' => '', 'button' => '', 'link' => 'groep/beregening/'],
            ],
            'hero without picture and title' => [['type' => 'hero', 'text' => 'x'], null],
            'banner without picture goes' => [['type' => 'banners', 'items' => [['title' => 'x']]], null],
            'product column of an unknown group' => [
                ['type' => 'product-columns', 'items' => [['title' => 'Nieuw', 'group' => 'onbekend', 'codes' => ['ab-1', '<x>']]]],
                ['type' => 'product-columns', 'items' => [['title' => 'Nieuw', 'group' => '', 'codes' => ['AB-1']]]],
            ],
            'business form is only on when it says true' => [
                ['type' => 'business', 'title' => 'Zakelijk', 'form' => 'yes'],
                ['type' => 'business', 'image' => '', 'title' => 'Zakelijk', 'text' => '', 'button' => '', 'link' => '', 'form' => false],
            ],
            'empty space has only a known height and no space of its own' => [
                ['type' => 'space', 'size' => '300px', 'look' => ['space' => 'ruim', 'phone' => false]],
                ['type' => 'space', 'size' => 'normaal', 'look' => ['phone' => false]],
            ],
            'empty space with a height' => [['type' => 'space', 'size' => 'extra'], ['type' => 'space', 'size' => 'extra']],
            'articles of a main category with an underscore' => [
                ['type' => 'products', 'mode' => 'category', 'category' => 'beregening_nieuw'],
                ['type' => 'products', 'title' => '', 'mode' => 'category', 'codes' => [], 'category' => 'beregening_nieuw', 'limit' => 6],
            ],
            'articles of a category that is no address' => [['type' => 'products', 'mode' => 'category', 'category' => '../x'], null],
            'planner has no fields' => [['type' => 'planner', 'title' => 'x'], ['type' => 'planner']],
            'look: only known values that differ from normal' => [
                ['type' => 'columns', 'items' => [['title' => 'A']], 'look' => ['bg' => 'navy', 'space' => 'ruim', 'pc' => false, 'phone' => true, 'css' => 'x']],
                ['type' => 'columns', 'items' => [['title' => 'A', 'text' => '']], 'look' => ['bg' => 'navy', 'space' => 'ruim', 'pc' => false]],
            ],
            'look: an unknown colour and a colour on a block that has its own' => [
                ['type' => 'quote', 'text' => 'Citaat', 'look' => ['bg' => 'navy', 'space' => '12px']],
                ['type' => 'quote', 'text' => 'Citaat'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>|null  $expected
     */
    #[DataProvider('blocks')]
    public function test_a_block_keeps_only_its_own_clean_fields(array $input, ?array $expected): void
    {
        $this->assertSame($expected, BlockSanitizer::block($input));
    }

    public function test_a_kind_that_a_page_has_once_is_not_kept_twice(): void
    {
        $blocks = BlockSanitizer::blocks([['type' => 'planner'], ['type' => 'quote', 'text' => 'Een'], ['type' => 'planner'], ['type' => 'quote', 'text' => 'Twee'], 'x']);

        $this->assertSame(['planner', 'quote', 'quote'], array_column($blocks, 'type'));
        $this->assertSame([['type' => 'planner'], null], BlockSanitizer::each([['type' => 'planner'], ['type' => 'planner']]));
    }

    public function test_too_many_blocks_are_refused(): void
    {
        $this->expectException(ContentRefused::class);
        BlockSanitizer::blocks(array_fill(0, BlockSanitizer::MAX_BLOCKS + 1, ['type' => 'quote', 'text' => 'x']));
    }

    public function test_the_old_start_page_becomes_blocks_in_the_old_order(): void
    {
        $site = ContentDefaults::site();
        $home = HomeBlocks::fromSite([...$site, 'quote' => ['enabled' => false, 'text' => 'Uit'], 'brands' => ['enabled' => true, 'title' => 'Merken', 'items' => []]]);

        $types = array_column($home['blocks'], 'type');
        $this->assertSame(['hero', 'assortment', 'planner', 'popular', 'banners', 'product-columns', 'benefits', 'quote', 'business'], array_values(array_filter($types, static fn (mixed $type): bool => $type !== 'brands')));
        $quote = $home['blocks'][(int) array_search('quote', $types, true)];
        $this->assertSame(['type' => 'quote', 'text' => 'Uit', 'look' => ['pc' => false, 'phone' => false]], $quote);
        $this->assertSame($home, HomeBlocks::clean($home));
    }
}
