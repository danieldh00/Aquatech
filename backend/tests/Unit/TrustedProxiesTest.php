<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TrustedProxiesTest extends TestCase
{
    #[Test]
    public function wildcard_is_passed_as_string(): void
    {
        $this->assertSame('*', AppServiceProvider::trustedProxies(['*']));
        $this->assertSame('*', AppServiceProvider::trustedProxies([' * ']));
    }

    #[Test]
    public function explicit_proxies_stay_a_list(): void
    {
        $this->assertSame(['10.0.0.1', '10.0.0.2'], AppServiceProvider::trustedProxies(['10.0.0.1', ' 10.0.0.2']));
        $this->assertSame([], AppServiceProvider::trustedProxies([]));
    }
}
