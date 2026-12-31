<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The shop pages while the module Webshop is off, as on the production Hub before the new shop opens (Melding: TAK-0625). */
final class CloseShopPagesTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutOldShop();
    }

    public function test_the_front_door_goes_to_the_app(): void
    {
        // Relative and with the slash: an absolute address loses it, and behind the proxy it names the wrong host.
        $this->assertSame('/app/', $this->get('/')->assertStatus(302)->headers->get('Location'));
    }

    /** @return iterable<string, array{string}> */
    public static function shopPages(): iterable
    {
        foreach (['/product/slang/', '/groep/pompen/', '/categorie/pompen/', '/zoeken/?q=pomp', '/over-ons/', '/kennisbank/', '/contact/', '/groothandel/', '/winkelwagen/', '/afrekenen/', '/test/', '/test/product/slang/'] as $address) {
            yield $address => [$address];
        }
    }

    #[DataProvider('shopPages')]
    public function test_a_shop_page_is_not_found(string $address): void
    {
        $this->get($address)->assertNotFound()->assertSeeText('Niet gevonden.');
    }

    public function test_sending_a_shop_form_is_refused_too(): void
    {
        $this->post('/contact/', ['name' => 'Jan'])->assertNotFound();
        $this->assertDatabaseCount('inquiries', 0);
    }

    public function test_the_pages_of_a_customer_stay_open(): void
    {
        self::answeredHere($this->get('/inloggen'), 302)->assertRedirect('inloggen/');
    }

    public function test_the_shop_opens_with_the_module(): void
    {
        app(Settings::class)->set('modules', ['webshop' => true]);
        $this->get('/')->assertOk();
    }
}
