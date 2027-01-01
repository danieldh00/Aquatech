<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Pages\CompanyDetails;
use App\Domains\Website\Settings\WebsiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** The details of the company at the bottom of every page and for search engines. */
final class WebsiteCompanyDetailsTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    public function test_without_a_change_the_site_shows_what_it_always_did(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('footer.company.phone', '06-47212019')->where('footer.company.tel', '0647212019')
            ->where('footer.company.social', [['icon' => 'fa-instagram', 'name' => 'Instagram', 'url' => 'https://www.instagram.com/hvtberegening/']])
            ->where('footer.company.pages.1', ['path' => '/over-ons', 'label' => 'Over ons'])->has('footer.company.pages', 5)
            ->where('footer.company.documents.1.path', '/pdf/privacyverklaring-aquatech-service.pdf'));
    }

    public function test_a_change_is_on_every_page_at_once_and_for_search_engines_too(): void
    {
        $this->get('/over-ons')->assertOk();
        app(WebsiteSettings::class)->save([
            WebsiteSettings::PHONE => '0341-123456',
            WebsiteSettings::STREET => 'Dorpsstraat 1',
            WebsiteSettings::INSTAGRAM => 'https://www.instagram.com/voorbeeld/',
            WebsiteSettings::FACEBOOK => 'https://www.facebook.com/voorbeeld',
            WebsiteSettings::WHATSAPP => '06-12345678',
            WebsiteSettings::FOOTER_PAGES => "Contact | /contact\r\n\r\nWebshop | https://example.com/winkel?a=b",
        ]);

        foreach (['/over-ons', '/contact', '/diensten/beregening-voor-tuin'] as $address) {
            $answer = $this->get($address)->assertOk();
            $company = data_get($answer->inertiaProps(), 'footer.company');
            $this->assertIsArray($company);
            $this->assertSame(['0341-123456', '0341123456', 'Dorpsstraat 1'], [$company['phone'], $company['tel'], $company['street']]);
            $this->assertSame(['https://www.instagram.com/voorbeeld/', 'https://www.facebook.com/voorbeeld', 'https://wa.me/31612345678'], array_column((array) $company['social'], 'url'));
            $this->assertSame([['path' => '/contact', 'label' => 'Contact'], ['path' => 'https://example.com/winkel?a=b', 'label' => 'Webshop']], $company['pages']);
            $html = (string) $answer->getContent();
            $this->assertStringContainsString('"telephone":"+31341123456"', $html);
            $this->assertStringContainsString('"streetAddress":"Dorpsstraat 1"', $html);
            $this->assertStringContainsString('"sameAs":["https://www.instagram.com/voorbeeld/","https://www.facebook.com/voorbeeld"]', $html);
        }
    }

    public function test_an_account_can_be_taken_away(): void
    {
        app(WebsiteSettings::class)->save([WebsiteSettings::INSTAGRAM => '']);

        $this->assertSame([], CompanyDetails::shown()['social']);
        $this->assertStringNotContainsString('sameAs', (string) $this->get('/')->getContent());
    }
}
