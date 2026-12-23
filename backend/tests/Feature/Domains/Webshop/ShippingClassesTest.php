<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\Category;
use App\Domains\Webshop\ShippingClasses\ClassResolver;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Shipping classes (Melding: TAK-0080, ADR 0152): the start set, replacing the list, island postcodes, the default
 * class per category, the class per article and packaging, and which class a line gets.
 */
final class ShippingClassesTest extends TestCase
{
    use RefreshDatabase, WebshopOn;

    /**
     * @param  array<string, mixed>  $fields
     */
    private function article(string $code, array $fields = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'stuk', 'vat_rate' => 21, ...$fields])->save();

        return $article->refresh();
    }

    private function category(string $name, ?Category $parent = null): Category
    {
        $category = new Category;
        $category->forceFill(['name' => $name, 'sort' => 0, 'level' => $parent === null ? 1 : $parent->level + 1, 'parent_id' => $parent?->id])->save();

        return $category;
    }

    /**
     * The classes as the screen sends them back, by name.
     *
     * @return array<string, array<string, mixed>>
     */
    private function byName(): array
    {
        return array_column(app(ShippingClasses::class)->rows(), null, 'name');
    }

    /**
     * The classes of a screen answer.
     *
     * @param  TestResponse<Response>  $response
     * @return list<array<string, mixed>&array{id: string, name: string}>
     */
    private function classesOf(TestResponse $response): array
    {
        $classes = $response->json('data.classes');
        $this->assertIsArray($classes);

        /** @var list<array<string, mixed>&array{id: string, name: string}> $classes */
        return $classes;
    }

    public function test_the_screen_needs_beheer_creates_the_start_set_once_and_checks_the_input(): void
    {
        $this->getJson('/api/webshop/shipping-classes')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('artikelen.volledig')->create());
        $this->getJson('/api/webshop/shipping-classes')->assertForbidden();
        $this->putJson('/api/webshop/shipping-classes', ['classes' => [], 'islands' => []])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $response = $this->getJson('/api/webshop/shipping-classes')->assertOk()
            ->assertJsonPath('data.classes.0.name', 'Doos/rol (DPD)')
            ->assertJsonPath('data.classes.0.rate_cents', 740)
            ->assertJsonPath('data.classes.2.free_private_cents', null)
            ->assertJsonPath('data.classes.5.pickup_only', true)
            ->assertJsonPath('data.islands.0.name', 'Texel');
        $this->assertCount(6, $this->classesOf($response));
        $this->getJson('/api/webshop/shipping-classes')->assertOk();
        $this->assertSame(6, ShippingClass::query()->count());

        $classes = $this->classesOf($response);
        $bad = $classes;
        $bad[1]['name'] = 'doos/rol (dpd)';
        $this->putJson('/api/webshop/shipping-classes', ['classes' => $bad, 'islands' => []])->assertUnprocessable()->assertJsonValidationErrors('classes.1.name');
        $bad = $classes;
        $bad[0]['island_rule'] = 'soms';
        $this->putJson('/api/webshop/shipping-classes', ['classes' => $bad, 'islands' => []])->assertUnprocessable()->assertJsonValidationErrors('classes.0.island_rule');
        $this->putJson('/api/webshop/shipping-classes', ['classes' => $classes, 'islands' => [['name' => 'Texel', 'from' => 1797, 'to' => 1791]]])
            ->assertUnprocessable()->assertJsonValidationErrors('islands.0.to');
        $bad = $classes;
        $bad[0]['id'] = '00000000-0000-4000-8000-000000000000';
        $this->putJson('/api/webshop/shipping-classes', ['classes' => $bad, 'islands' => []])->assertUnprocessable()->assertJsonValidationErrors('classes');
    }

    public function test_the_list_is_replaced_in_order_and_a_deleted_class_is_forgotten_everywhere(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $classes = $this->classesOf($this->getJson('/api/webshop/shipping-classes'));
        $pallet = $classes[2]['id'];
        $category = $this->category('Pompen');
        $article = $this->article('P-1', ['shipping_class_id' => $pallet, 'shipping_switch_qty' => 20, 'shipping_switch_class_id' => $pallet, 'shipping_packaging_classes' => json_encode(['PAL' => $pallet, 'DOOS' => $classes[0]['id']])]);

        // Move "Lengtetransport" to the front, drop "Europallet", add a new class and set a category default.
        $next = [$classes[4], $classes[0], $classes[1], $classes[3], $classes[5], ['id' => null, 'name' => 'Koerier', 'rate_cents' => 2500, 'free_private_cents' => null, 'free_business_cents' => null, 'free_wholesale_cents' => null, 'pickup_only' => false, 'island_rule' => 'toeslag', 'island_surcharge_cents' => 500]];
        $next[1]['island_rule'] = 'normaal';
        $this->putJson('/api/webshop/shipping-classes', [
            'classes' => $next,
            'islands' => [['name' => 'Texel', 'from' => 1791, 'to' => 1797]],
            'categories' => [['id' => $category->id, 'shipping_class_id' => $classes[1]['id']]],
        ])->assertOk()
            ->assertJsonPath('data.classes.0.name', 'Lengtetransport')
            ->assertJsonPath('data.classes.1.island_surcharge_cents', 0)
            ->assertJsonPath('data.classes.5.name', 'Koerier')
            ->assertJsonPath('data.islands.0.to', 1797)
            ->assertJsonPath('data.categories.0.sort', 0)
            ->assertJsonPath('data.categories.0.shipping_class_id', $classes[1]['id']);

        $this->assertSame(0, $this->byName()['Lengtetransport']['sort']);
        $this->assertArrayNotHasKey('Europallet', $this->byName());
        $row = DB::table('articles')->where('id', $article->id)->first(['shipping_class_id', 'shipping_switch_class_id', 'shipping_packaging_classes']);
        $this->assertNotNull($row);
        $this->assertNull($row->shipping_class_id);
        $this->assertNull($row->shipping_switch_class_id);
        $this->assertSame(['DOOS' => $classes[0]['id']], json_decode(is_string($row->shipping_packaging_classes) ? $row->shipping_packaging_classes : '', true));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.shipping_classes_updated')->count());

        // An emptied list stays empty: the start set comes only once.
        $this->putJson('/api/webshop/shipping-classes', ['classes' => [], 'islands' => []])->assertOk();
        $this->getJson('/api/webshop/shipping-classes')->assertOk()->assertJsonCount(0, 'data.classes');
    }

    public function test_the_article_class_follows_group_and_category_and_is_checked(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $classes = array_column($this->classesOf($this->getJson('/api/webshop/shipping-classes')), 'id', 'name');
        $main = $this->category('Beregening');
        $sub = $this->category('Pompen', $main);
        DB::table('item_categories')->where('id', $main->id)->update(['shipping_class_id' => $classes['Losse bulk']]);
        $group = $this->article('PG', ['is_group' => true, 'category_id' => $sub->id]);
        $item = $this->article('PG-1', ['group_id' => $group->id]);
        $packaging = new ArticlePackaging;
        $packaging->forceFill(['article_id' => $item->id, 'code' => 'PAL', 'name' => 'Pallet', 'factor' => 40, 'audience' => 'iedereen'])->save();
        $url = '/api/articles/'.$item->id.'/shipping-class';

        $this->getJson('/api/articles/00000000-0000-4000-8000-000000000000/shipping-class')->assertNotFound();

        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.applies.source', 'categorie')
            ->assertJsonPath('data.applies.source_name', 'Beregening')
            ->assertJsonPath('data.applies.class_id', $classes['Losse bulk'])
            ->assertJsonPath('data.packagings.0.code', 'PAL')
            ->assertJsonPath('data.is_sub_item', true);

        DB::table('articles')->where('id', $group->id)->update(['shipping_class_id' => $classes['Doos/rol (DPD)']]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.applies.source', 'artikelgroep')->assertJsonPath('data.applies.source_name', 'Artikel PG');

        $valid = ['shipping_class_id' => null, 'switch_qty' => 20, 'switch_class_id' => $classes['Europallet'], 'packagings' => [['code' => 'PAL', 'shipping_class_id' => $classes['Europallet']]]];
        $this->putJson($url, [...$valid, 'switch_class_id' => null])->assertUnprocessable()->assertJsonValidationErrors('switch_class_id');
        $this->putJson($url, [...$valid, 'packagings' => [['code' => 'KIST', 'shipping_class_id' => null]]])->assertUnprocessable()->assertJsonValidationErrors('packagings');
        $this->putJson($url, [...$valid, 'shipping_class_id' => '00000000-0000-4000-8000-000000000000'])->assertUnprocessable()->assertJsonValidationErrors('shipping_class_id');
        $this->putJson($url, [...$valid, 'switch_qty' => '20'])->assertOk()
            ->assertJsonPath('data.switch_qty', 20)
            ->assertJsonPath('data.packagings.0.shipping_class_id', $classes['Europallet']);
        $this->assertSame(1, DB::table('audit_log')->where('event', 'articles.shipping_class_updated')->count());

        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, $valid)->assertForbidden();
    }

    public function test_a_line_gets_the_heaviest_of_packaging_article_and_quantity_switch(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $classes = app(ShippingClasses::class)->all();
        $ids = array_column($classes, 'id', 'name');
        $pump = $this->article('POMP', ['shipping_class_id' => $ids['Doos/rol (DPD)'], 'shipping_switch_qty' => 20, 'shipping_switch_class_id' => $ids['Europallet'], 'shipping_packaging_classes' => json_encode(['10' => $ids['Losse bulk']])]);
        $loose = $this->article('LOS');
        $resolver = app(ClassResolver::class);

        $names = static fn (array $result): array => array_map(static fn (mixed $class): ?string => is_array($class) && is_string($class['name'] ?? null) ? $class['name'] : null, $result);
        $this->assertSame(['Doos/rol (DPD)', null], $names($resolver->forLines([
            ['article_id' => $pump->id, 'base_qty' => 19, 'packaging_code' => null],
            ['article_id' => $loose->id, 'base_qty' => 1, 'packaging_code' => null],
        ], $classes)));
        // 10 loose + one packaging of 10 = 20 in total: the switch counts over all lines.
        $this->assertSame(['Europallet', 'Europallet'], $names($resolver->forLines([
            ['article_id' => $pump->id, 'base_qty' => 10, 'packaging_code' => null],
            ['article_id' => $pump->id, 'base_qty' => 10, 'packaging_code' => '10'],
        ], $classes)));
        $this->assertSame(['Losse bulk'], $names($resolver->forLines([
            ['article_id' => $pump->id, 'base_qty' => 10, 'packaging_code' => '10'],
        ], $classes)));
    }

    public function test_the_article_route_needs_a_session(): void
    {
        $url = '/api/articles/'.$this->article('A-1')->id.'/shipping-class';
        $this->getJson($url)->assertUnauthorized();
        $this->putJson($url, [])->assertUnauthorized();
    }

    public function test_a_class_of_another_organisation_cannot_be_used(): void
    {
        $other = Tenant::query()->create(['name' => 'Ander bedrijf']);
        $this->actingAs(User::factory()->admin()->create());
        $classes = $this->classesOf($this->getJson('/api/webshop/shipping-classes'));
        DB::table('shipping_classes')->where('id', $classes[0]['id'])->update(['tenant_id' => $other->id]);
        $article = $this->article('X-1');

        $this->putJson('/api/articles/'.$article->id.'/shipping-class', ['shipping_class_id' => $classes[0]['id'], 'switch_qty' => null, 'switch_class_id' => null, 'packagings' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('shipping_class_id');
        DB::table('articles')->where('id', $article->id)->update(['tenant_id' => $other->id]);
        $this->getJson('/api/articles/'.$article->id.'/shipping-class')->assertNotFound();
        $this->putJson('/api/articles/'.$article->id.'/shipping-class', ['shipping_class_id' => null, 'switch_qty' => null, 'switch_class_id' => null, 'packagings' => []])->assertNotFound();
    }
}
