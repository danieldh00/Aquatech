<?php

namespace Tests\Feature\Domains\WorkOrders;

use App\Domains\Team\Role;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Photos of a work order (ADR 0081): upload with an optional thumbnail, list, change, delete and the picture itself. */
final class WorkOrderPhotosTest extends TestCase
{
    use RefreshDatabase;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    public function test_routes_need_sign_in_and_the_right_werkorders(): void
    {
        $this->getJson('/api/workorders/'.Str::uuid().'/photos')->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->workOrder();

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/workorders/'.$id.'/photos')->assertForbidden();
        $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png()], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_upload_list_change_show_and_delete(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->workOrder();

        $created = $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png(), 'kind' => 'voor', 'caption' => 'Achtertuin', 'customer_visible' => '0'], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('kind', 'voor')->assertJsonPath('caption', 'Achtertuin')->assertJsonPath('customer_visible', false);
        $photo = $created->json('id');
        $this->assertIsString($photo);

        // A photo is internal unless someone ticks "Klant ziet".
        $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('customer_visible', false);
        $this->getJson('/api/workorders/'.$id.'/photos')->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.image');
        $this->getJson('/api/workorders/'.$id)->assertOk()->assertJsonPath('photo_count', 2);
        $picture = $this->get('/api/workorders/'.$id.'/photos/'.$photo)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", (string) $picture->getContent());
        $this->get('/api/workorders/'.$id.'/photos/'.$photo.'?thumb=1')->assertOk();

        $this->patchJson('/api/workorders/'.$id.'/photos/'.$photo, ['customer_visible' => true, 'kind' => 'oplevering'])->assertOk()
            ->assertJsonPath('customer_visible', true)->assertJsonPath('kind', 'oplevering');
        $this->deleteJson('/api/workorders/'.$id.'/photos/'.$photo)->assertOk();
        $this->getJson('/api/workorders/'.$id.'/photos')->assertOk()->assertJsonCount(1, 'data');
        $this->get('/api/workorders/'.$id.'/photos/'.$photo)->assertNotFound();
    }

    public function test_a_retry_with_the_same_key_adds_the_photo_once(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->workOrder();
        $headers = ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()];
        $send = fn (array $more = [], array $as = []) => $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png(), ...$more], [...$headers, ...$as]);

        $first = $send()->assertCreated()->json('id');
        $send()->assertCreated()->assertJsonPath('id', $first);
        $send(['caption' => 'Anders'])->assertConflict();
        $this->getJson('/api/workorders/'.$id.'/photos')->assertOk()->assertJsonCount(1, 'data');
        $send([], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $this->getJson('/api/workorders/'.$id.'/photos')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_wrong_files_give_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->workOrder();

        $this->post('/api/workorders/'.$id.'/photos', [], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');
        // Without a thumbnail the whole photo would be stored twice.
        $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png()], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('thumb');
        $this->post('/api/workorders/'.$id.'/photos', ['photo' => UploadedFile::fake()->createWithContent('foto.jpg', 'geen beeld'), 'thumb' => $this->png()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_photo');
        $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => UploadedFile::fake()->createWithContent('mini.jpg', 'x')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_thumb');
        $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png(), 'kind' => 'later'], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('kind');
    }

    public function test_photos_of_another_organisation_or_work_order_give_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->workOrder();
        $other = $this->workOrder();
        $photo = $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png()], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->assertIsString($photo);

        $this->get('/api/workorders/'.$other.'/photos/'.$photo)->assertNotFound();
        $this->patchJson('/api/workorders/'.$other.'/photos/'.$photo, ['caption' => 'X'])->assertNotFound();
        $this->deleteJson('/api/workorders/'.$other.'/photos/'.$photo)->assertNotFound();

        DB::table('work_orders')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/workorders/'.$id.'/photos')->assertNotFound();
        $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png()], ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_an_executor_can_add_photos(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->workOrder();
        $role = new Role;
        $role->forceFill(['key' => 'uitvoerder-'.Str::lower(Str::random(6)), 'name' => 'Uitvoerder', 'kind' => 'medewerker', 'locked' => false, 'description' => '', 'rights' => ['werkorders.volledig', 'werkorders.uitvoerder']])->save();
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));

        $this->post('/api/workorders/'.$id.'/photos', ['photo' => $this->png(), 'thumb' => $this->png()], ['Accept' => 'application/json'])->assertCreated();
    }

    private function workOrder(): string
    {
        $id = $this->postJson('/api/workorders', ['title' => 'Onderhoud'])->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('foto.png', (string) base64_decode(self::PNG, true));
    }
}
