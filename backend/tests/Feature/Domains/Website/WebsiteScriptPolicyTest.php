<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Pages\PageCache;
use App\Domains\Website\Settings\WebsiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

final class WebsiteScriptPolicyTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string HEADER = 'Content-Security-Policy';

    public function test_every_page_says_which_scripts_belong_to_it(): void
    {
        PageCache::store()->clear();
        $pages = [$this->get('/'), $this->get('/'), $this->get('/bestaat-niet/echt-niet')];
        foreach ($pages as $page) {
            $policy = (string) $page->headers->get(self::HEADER);
            $this->assertStringStartsWith("script-src 'self' ", $policy);
            $this->assertStringContainsString("; object-src 'none'; base-uri 'self'", $policy);
            // Either of these would let a script in a text run again.
            $this->assertStringNotContainsString('unsafe', $policy);
            $this->assertDoesNotMatchRegularExpression('~[ ](?:\*|https?:|data:|blob:)(?=[ ;])~', $policy);
        }
        $this->get('/sitemap.xml')->assertHeaderMissing(self::HEADER);
    }

    /** The browser would refuse it, without anybody noticing. */
    public function test_the_templates_have_no_script_that_the_policy_refuses(): void
    {
        app(WebsiteSettings::class)->save([WebsiteSettings::ANALYTICS_ID => 'G-ABC123', WebsiteSettings::CLARITY_ID => 'abcdefghij', WebsiteSettings::TURNSTILE_KEY => 'sleutel', WebsiteSettings::TURNSTILE_SECRET => 'geheim']);
        foreach (['/', '/contact'] as $address) {
            preg_match_all('~<script\b([^>]*)>~i', (string) $this->get($address)->assertOk()->getContent(), $scripts);
            foreach ($scripts[1] as $attributes) {
                $this->assertMatchesRegularExpression('~\bsrc=|\btype="application/(?:ld\+)?json"~', $attributes);
            }
        }
    }
}
