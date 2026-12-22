<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Photos of a purchase order (Melding: TAK-0036): packing slip, CMR and damage, added at the receipt (right orderpick)
 * or on the order in the mobile app (Mobiele app: inkoop), shown in the logbook, kept per organisation.
 */
final class OrderPhotosTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    /** A placed order of one article; returns its id. */
    private function placedOrder(): string
    {
        $this->fakeStock();
        $this->stockUser();
        $supplier = $this->supplier('Irriplast');
        $article = $this->article('A-1');
        $id = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '5']]), 'id');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();

        return $id;
    }

    /** Gives the role installateur extra rights and signs in a user with it. */
    private function userWith(string ...$extra): User
    {
        $role = DB::table('roles')->where('key', 'installateur')->first(['id', 'rights']);
        $this->assertNotNull($role);
        $raw = $role->rights;
        $rights = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [];
        $this->assertIsArray($rights);
        DB::table('roles')->where('id', $role->id)->update(['rights' => json_encode([...$rights, ...$extra], JSON_THROW_ON_ERROR)]);

        return $this->stockUser();
    }

    /** @return array<string, mixed> */
    private function upload(string $kind, string $caption = ''): array
    {
        return ['photo' => $this->png(), 'thumb' => $this->png(), 'kind' => $kind, 'caption' => $caption];
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('foto.png', (string) base64_decode(self::PNG, true));
    }

    public function test_the_routes_need_login_and_the_right_rights(): void
    {
        $id = (string) Str::uuid7();
        $photo = (string) Str::uuid7();
        $this->getJson("/api/orderpick/receipts/{$id}/photos")->assertUnauthorized();
        $this->getJson("/api/purchasing/orders/{$id}/photos/{$photo}")->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('planner')->create());
        $this->getJson("/api/orderpick/receipts/{$id}/photos")->assertForbidden();
        $this->post("/api/orderpick/receipts/{$id}/photos", $this->upload('pakbon'), ['Accept' => 'application/json'])->assertForbidden();
        $this->getJson("/api/purchasing/orders/{$id}/photos")->assertForbidden();

        // Voorraad alone may see the photos of an order, but adding one in the app needs Mobiele app: inkoop.
        $this->stockUser();
        $this->getJson("/api/purchasing/orders/{$id}/photos")->assertNotFound();
        $this->post("/api/purchasing/orders/{$id}/photos", $this->upload('pakbon'), ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_a_picker_adds_photos_at_the_receipt_and_they_show_in_the_logbook(): void
    {
        $id = $this->placedOrder();

        $picker = User::factory()->withRole('picker')->create(['name' => 'Piet']);
        $this->actingAs($picker);
        $this->post("/api/orderpick/receipts/{$id}/photos", $this->upload('schade', '  Doos 2 ingedeukt '), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('kind', 'schade')->assertJsonPath('caption', 'Doos 2 ingedeukt')->assertJsonPath('by', 'Piet');
        $this->post("/api/orderpick/receipts/{$id}/photos", $this->upload('cmr'), ['Accept' => 'application/json'])->assertCreated();
        $list = $this->getJson("/api/orderpick/receipts/{$id}/photos")->assertOk()->assertJsonCount(2, 'data');
        $photoId = $list->json('data.1.id');
        $this->assertIsString($photoId);
        $this->assertSame('schade', $list->json('data.1.kind'));
        $this->assertStringNotContainsString('image', (string) $list->getContent());

        $picture = $this->get("/api/orderpick/receipts/{$id}/photos/{$photoId}?thumb=1")->assertOk();
        $this->assertSame('image/png', $picture->headers->get('Content-Type'));
        $this->assertSame('nosniff', $picture->headers->get('X-Content-Type-Options'));

        // Bad kind or a file that is no picture: refused, nothing kept.
        $this->post("/api/orderpick/receipts/{$id}/photos", $this->upload('selfie'), ['Accept' => 'application/json'])->assertUnprocessable();
        $text = UploadedFile::fake()->createWithContent('foto.png', 'geen foto');
        $this->post("/api/orderpick/receipts/{$id}/photos", ['photo' => $text, 'thumb' => $this->png(), 'kind' => 'pakbon'], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame(2, DB::table('purchase_order_photos')->count());

        // The logbook of the order in the mobile app has one line per photo, naming the photo.
        $this->userWith('mobiel.app', 'mobiel.inkoop');
        $timeline = $this->getJson("/api/purchasing/orders/{$id}/timeline")->assertOk();
        $all = $timeline->json('events');
        $this->assertIsArray($all);
        /** @var array<int, array<string, mixed>> $all */
        $events = collect($all)->where('kind', 'foto')->values();
        $this->assertCount(2, $events);
        $damage = $events->firstWhere('topic', 'schade');
        $this->assertIsArray($damage);
        $this->assertSame($photoId, $damage['photo_id']);
        $this->assertSame('Doos 2 ingedeukt', $damage['body']);
        $this->assertSame('Piet', $damage['by']);
        $this->get("/api/purchasing/orders/{$id}/photos/{$photoId}")->assertOk();
        $this->post("/api/purchasing/orders/{$id}/photos", $this->upload('pakbon'), ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_photos_of_another_organisation_are_not_found(): void
    {
        $id = $this->placedOrder();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $photoId = $this->post("/api/orderpick/receipts/{$id}/photos", $this->upload('pakbon'), ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->assertIsString($photoId);

        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('purchase_order_lines')->where('order_id', $id)->update(['tenant_id' => $other->id]);
        DB::table('purchase_orders')->where('id', $id)->update(['tenant_id' => $other->id]);
        $this->getJson("/api/orderpick/receipts/{$id}/photos")->assertNotFound();
        $this->get("/api/orderpick/receipts/{$id}/photos/{$photoId}")->assertNotFound();
        $this->post("/api/orderpick/receipts/{$id}/photos", $this->upload('pakbon'), ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_the_receipt_has_no_photos_of_a_concept_and_an_unknown_photo_is_not_found(): void
    {
        $this->fakeStock();
        $this->stockUser();
        $concept = $this->text($this->order($this->supplier('Bosta'), [['article_id' => $this->article('B-1'), 'quantity' => '2']]), 'id');
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson("/api/orderpick/receipts/{$concept}/photos")->assertConflict()->assertJsonPath('code', 'not_receivable');
        $this->post("/api/orderpick/receipts/{$concept}/photos", $this->upload('pakbon'), ['Accept' => 'application/json'])->assertConflict();

        $id = $this->placedOrder();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->get("/api/orderpick/receipts/{$id}/photos/".Str::uuid7())->assertNotFound();
        $this->post("/api/orderpick/receipts/{$id}/photos", ['photo' => $this->png(), 'kind' => 'pakbon'], ['Accept' => 'application/json'])->assertUnprocessable();
    }
}
