<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use Tests\TestCase;

/**
 * Parity of the default legal pages (Melding: TAK-0183): /pagina/<legal slug>/ without an own page from Beheer shows the
 * default terms, privacy statement, cookie statement or right of withdrawal (legal-pages.js and cookie-notice.js of the
 * old storefront), with the company facts and only the services the shop uses; an own page with the slug wins. The
 * golden file comes from the old code (scripts/omzetting/pariteit/winkelmodellen.mjs); menus and feeds are those of
 * winkelmodellen.json.
 *
 * @phpstan-type Services array{analytics: bool, clarity: bool, captcha: bool, guestOrders: bool, onlinePayment: bool}
 * @phpstan-type Golden array{version: string, today: string, cases: list<array{api: array<string, mixed>, menu: int, feed: int, shop: array<string, mixed>, plannerOn: bool, services: Services, route: string, model: array<string, mixed>|null}>}
 * @phpstan-type Shared array{menus: list<array<string, mixed>|null>, cmsFeeds: list<array<string, mixed>>}
 */
final class WinkelmodellenJuridischTest extends TestCase
{
    /** @var Golden */
    private array $golden;

    /** @var Shared */
    private array $shared;

    /** The same file with objects kept as objects, so an empty object stays {} and an empty list []. */
    private \stdClass $expected;

    protected function setUp(): void
    {
        parent::setUp();
        $file = __DIR__.'/../../Fixtures/Pariteit/winkelmodellen-juridisch.json';
        /** @var Golden $decoded */
        $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $this->golden = $decoded;
        /** @var Shared $shared */
        $shared = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->shared = $shared;
        $expected = json_decode((string) file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $expected);
        $this->expected = $expected;
    }

    public function test_the_default_legal_pages_match_the_old_shop(): void
    {
        $this->assertCount(120, $this->golden['cases']);
        $defaults = 0;
        foreach ($this->golden['cases'] as $index => $case) {
            $content = ShopPublicContent::from([...$case['api'], 'menu' => $this->shared['menus'][$case['menu']]]);
            $catalogue = ShopCatalogue::build($this->shared['cmsFeeds'][$case['feed']], $content['tree']);
            /** @var list<array<string, mixed>> $groups */
            $groups = $catalogue['groups'];
            $input = [
                'content' => $content, 'shop' => $case['shop'], 'groups' => $groups, 'catalogue' => $catalogue,
                'plannerOn' => $case['plannerOn'], 'version' => $this->golden['version'], 'today' => $this->golden['today'],
            ];
            /** @phpstan-ignore argument.type (the golden flags have the shape of ShopPageState::flags) */
            $model = NativeShopPages::cmsModel($case['route'], '', $input, $case['services']);
            $label = "case {$index} /{$case['route']}";
            if ($case['model'] === null) {
                $this->assertNull($model, $label);

                continue;
            }
            $this->assertNotNull($model, $label);
            $cases = $this->expected->cases ?? null;
            $expected = is_array($cases) && ($cases[$index] ?? null) instanceof \stdClass ? ($cases[$index]->model ?? null) : null;
            $this->assertInstanceOf(\stdClass::class, $expected, $label);
            foreach ((array) $expected as $key => $value) {
                if ($key === 'scripts' && $value instanceof \stdClass) {
                    // The old shop forgot the script of the choice list on a page with an artikelgroep (ADR 0177).
                    $value->subItems = str_contains((string) json_encode($model['page'] ?? null), '"subItems":[{');
                }
                $this->assertSame(self::canonical($value), self::canonical($model[$key] ?? null), "{$label} {$key}");
            }
            $this->assertSame(array_keys($case['model']), array_keys($model), "{$label} keys");
            $page = $model['page'] ?? null;
            $defaults += is_array($page) && ($page['title'] ?? null) !== 'Eigen tekst' ? 1 : 0;
        }
        $this->assertGreaterThan(80, $defaults);
    }

    /**
     * Canonical JSON of a value: keys of objects sorted, lists in their order.
     */
    private static function canonical(mixed $value): string
    {
        $sort = static function (mixed $item) use (&$sort): mixed {
            if (is_object($item)) {
                $item = (array) $item;
                if ($item === []) {
                    return new \stdClass;
                }
            }
            if (! is_array($item)) {
                return $item;
            }
            $item = array_map($sort, $item);
            if (! array_is_list($item)) {
                ksort($item, SORT_STRING);
            }

            return $item;
        };

        return (string) json_encode($sort(json_decode((string) json_encode($value, JSON_THROW_ON_ERROR))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
