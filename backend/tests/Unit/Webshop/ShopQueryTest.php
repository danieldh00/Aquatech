<?php

namespace Tests\Unit\Webshop;

use App\Domains\Webshop\Storefront\Models\ShopQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An address with a NUL byte in a key (scanners send those) gives a page, not an error (Melding: TAK-0392). */
final class ShopQueryTest extends TestCase
{
    /** @return list<array{string}> */
    public static function addresses(): array
    {
        return [['q=buis&%00a=1'], ['q=buis&x[%00a]=1'], ['q=buis&x[b][%00a]=1']];
    }

    #[DataProvider('addresses')]
    public function test_a_key_that_starts_with_a_nul_byte_is_ignored(string $address): void
    {
        $this->assertSame('buis', ShopQuery::parse($address)['q'] ?? null);
    }
}
