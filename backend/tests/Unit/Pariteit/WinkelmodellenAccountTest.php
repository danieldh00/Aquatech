<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Storefront\Models\AccountPageModel;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use Tests\TestCase;

/**
 * Parity of the account page models built in PHP with the old storefront (Melding: TAK-0183): every model of
 * storefront-vue-account-model.js (log in, register, forgotten and new password, confirm e-mail address, Mijn account,
 * Mijn bestellingen, project lists, quotes and the quote request form) on random inputs as the webshop API gives them,
 * including missing fields, numbers as text and unknown notice codes. The golden file comes from the old code itself
 * (scripts/omzetting/pariteit/winkelmodellen.mjs).
 *
 * @phpstan-type Golden array{now: int, today: string, version: string, cases: list<array{api: array<string, mixed>, menu: int, catalogue: int, shop: array<string, mixed>, plannerOn: bool, kind: string, args: array<string, mixed>, model: array<string, mixed>}>}
 */
final class WinkelmodellenAccountTest extends TestCase
{
    public function test_the_account_page_models_match_the_old_shop(): void
    {
        $file = (string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen-account.json');
        /** @var Golden $golden */
        $golden = json_decode($file, true, 512, JSON_THROW_ON_ERROR);
        $expected = json_decode($file, false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $expected);
        $this->assertIsArray($expected->cases);
        /** @var array{menus: list<array<string, mixed>|null>, catalogues: list<array{catalogue: array{groups: list<array<string, mixed>>}}>} $main */
        $main = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(240, $golden['cases']);
        $opened = (string) $golden['now'];
        $kinds = [];
        foreach ($golden['cases'] as $index => $case) {
            $input = [
                'content' => ShopPublicContent::from([...$case['api'], 'menu' => $main['menus'][$case['menu']]]), 'shop' => $case['shop'],
                'groups' => $main['catalogues'][$case['catalogue']]['catalogue']['groups'], 'plannerOn' => $case['plannerOn'], 'version' => $golden['version'], 'today' => $golden['today'],
            ];
            $args = $case['args'];
            $kinds[$case['kind']] = true;
            // The arguments in the order of the PHP model, as the handlers in NativeShopPages pass them.
            $arguments = match ($case['kind']) {
                'login' => [$args['next']],
                'register' => [$args['next'], $opened],
                'forgot' => [$opened],
                'reset', 'verify' => [$args['link']],
                'account' => [$args['viewer'], $args, $opened],
                'orders' => [$args['list'], $args['page'], $args['pageSize'], $args['backorders']],
                'projectLists', 'quotes' => [$args['result'], $args['notice']],
                'projectList' => [$args['list'], $args['notice']],
                'quote' => [$args['quote'], $args['notice']],
                default => [$args['lists'], $args['values'], $args['error']],
            };
            $method = $case['kind'] === 'quoteForm' ? 'quoteForm' : $case['kind'];
            $model = AccountPageModel::{$method}($input, ...$arguments);
            $this->assertIsArray($model);
            $this->assertInstanceOf(\stdClass::class, $expected->cases[$index]);
            foreach ((array) $expected->cases[$index]->model as $key => $value) {
                $this->assertSame(Canonical::json($value), Canonical::json($model[$key] ?? null), "case {$index} {$case['kind']} {$key}");
            }
            $this->assertSame(array_keys($case['model']), array_keys($model), "case {$index} keys");
            $this->assertIsArray($model['page']);
            $this->assertIsArray($case['model']['page']);
            $this->assertSame(array_keys($case['model']['page']), array_keys($model['page']), "case {$index} page keys");
        }
        $this->assertCount(12, $kinds);
    }
}
