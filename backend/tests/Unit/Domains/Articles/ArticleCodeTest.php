<?php

namespace Tests\Unit\Domains\Articles;

use App\Domains\Articles\ArticleCode;
use PHPUnit\Framework\TestCase;

final class ArticleCodeTest extends TestCase
{
    public function test_thread_sizes_are_read_as_typed(): void
    {
        $this->assertSame(['code' => '34'], ArticleCode::threadCode('3/4"'));
        $this->assertSame(['code' => '34'], ArticleCode::threadCode('¾'));
        $this->assertSame(['code' => '114'], ArticleCode::threadCode('1 1/4 inch'));
        $this->assertSame(['code' => '1'], ArticleCode::threadCode('1'));
        $this->assertSame(['code' => ''], ArticleCode::threadCode(''));
        $this->assertArrayHasKey('error', ArticleCode::threadCode('5/7"'));
        $this->assertArrayHasKey('error', ArticleCode::threadCode('dik'));
    }

    public function test_build_and_parse(): void
    {
        $this->assertSame(['code' => 'UD.KBI.20.12'], ArticleCode::build('UD', 'KBI', '20', '12'));
        $this->assertSame(['code' => 'KBI.20'], ArticleCode::build('', 'KBI', '20'));
        $this->assertArrayHasKey('error', ArticleCode::build('ud', 'KBI'));
        $this->assertArrayHasKey('error', ArticleCode::build('UD', 'KBI', '', '12'));
        $this->assertSame(['brand' => 'UD', 'kind' => 'KBI-2', 'diameter' => '', 'thread' => ''], ArticleCode::parse('UD.KBI-2'));
        $this->assertNull(ArticleCode::parse('SPR-100'));
    }

    public function test_sub_articles_sort_small_to_large(): void
    {
        // A free code (VRIJ) and a bare kind without diameter (UD.KBI) sort after every code with a size.
        $codes = ['KBI.32.1', 'UD.KBI', 'KBI.20.34', 'VRIJ', 'KBI.20.12', 'KBI.25.114'];
        usort($codes, ArticleCode::compare(...));

        $this->assertSame(['KBI.20.12', 'KBI.20.34', 'KBI.25.114', 'KBI.32.1', 'UD.KBI', 'VRIJ'], $codes);
    }
}
