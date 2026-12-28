<?php

namespace Tests\Feature\Domains\Notes;

use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Own tasks and notes in the mobile app (Melding: TAK-0036): only the author sees them, a photo is kept encrypted, and
 * the right and the module part close the routes.
 */
final class NotesTest extends TestCase
{
    use RefreshDatabase;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('foto.png', (string) base64_decode(self::PNG, true));
    }

    public function test_the_routes_need_login_and_the_right(): void
    {
        $id = (string) Str::uuid7();
        $this->getJson('/api/notes')->assertUnauthorized();
        $this->postJson('/api/notes', ['kind' => 'taak', 'body' => 'x'])->assertUnauthorized();
        $this->getJson("/api/notes/{$id}/photo")->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('planner')->create());
        $this->getJson('/api/notes')->assertForbidden();
        $this->postJson('/api/notes', ['kind' => 'taak', 'body' => 'x'])->assertForbidden();
        $this->patchJson("/api/notes/{$id}", ['done' => true])->assertForbidden();
    }

    public function test_a_user_adds_ticks_off_and_deletes_own_tasks(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/notes', ['kind' => 'iets', 'body' => ''])->assertUnprocessable()->assertJsonValidationErrors(['kind', 'body']);
        $this->postJson('/api/notes', ['kind' => 'taak', 'body' => 'x', 'due_on' => '16-12-2026'])->assertUnprocessable()->assertJsonValidationErrors(['due_on']);

        $task = $this->postJson('/api/notes', ['kind' => 'taak', 'body' => '  Klep bestellen voor Jansen ', 'due_on' => '2026-12-20'])
            ->assertCreated()->assertJsonPath('body', 'Klep bestellen voor Jansen')->assertJsonPath('due_on', '2026-12-20')->json('id');
        $this->assertIsString($task);
        // A note never has a date.
        $this->postJson('/api/notes', ['kind' => 'notitie', 'body' => 'Sproeier lekt bij de oprit', 'due_on' => '2026-12-20'])
            ->assertCreated()->assertJsonPath('due_on', null)->assertJsonPath('has_photo', false);

        $this->getJson('/api/notes')->assertOk()->assertJsonCount(2, 'open')->assertJsonCount(0, 'done')->assertJsonPath('open.0.id', $task);

        $this->patchJson("/api/notes/{$task}", ['done' => true])->assertOk()->assertJsonPath('kind', 'taak');
        $this->getJson('/api/notes')->assertJsonCount(1, 'open')->assertJsonCount(1, 'done')->assertJsonPath('done.0.id', $task);
        $this->patchJson("/api/notes/{$task}", ['done' => false, 'body' => 'Klep bestellen', 'due_on' => null])->assertOk()
            ->assertJsonPath('done_at', null)->assertJsonPath('body', 'Klep bestellen')->assertJsonPath('due_on', null);
        $this->patchJson("/api/notes/{$task}", ['body' => ''])->assertUnprocessable();

        $this->deleteJson("/api/notes/{$task}")->assertNoContent();
        $this->deleteJson("/api/notes/{$task}")->assertNotFound();
        $this->assertDatabaseCount('notes', 1);
    }

    public function test_a_photo_is_kept_encrypted_and_served_only_to_the_author(): void
    {
        $author = User::factory()->admin()->create();
        $this->actingAs($author);
        $this->post('/api/notes', ['kind' => 'notitie', 'body' => 'Schade aan de pomp', 'photo' => $this->png()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['thumb']);
        $bad = UploadedFile::fake()->createWithContent('foto.png', 'geen foto');
        $this->post('/api/notes', ['kind' => 'notitie', 'body' => 'x', 'photo' => $bad, 'thumb' => $this->png()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['photo']);

        $id = $this->post('/api/notes', ['kind' => 'notitie', 'body' => 'Schade aan de pomp', 'photo' => $this->png(), 'thumb' => $this->png()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('has_photo', true)->json('id');
        $this->assertIsString($id);
        $stored = DB::table('notes')->where('id', $id)->value('photo');
        $this->assertIsString($stored);
        // Compare with the image itself: the random letters of an encrypted text can contain "PNG" by chance.
        $this->assertStringNotContainsString((string) base64_decode(self::PNG, true), $stored);
        $this->assertStringNotContainsString(self::PNG, $stored);
        $this->get("/api/notes/{$id}/photo")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("/api/notes/{$id}/photo?thumb=1")->assertOk();

        // Someone else, even a beheerder, never sees, changes or deletes it.
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/notes')->assertOk()->assertJsonCount(0, 'open');
        $this->get("/api/notes/{$id}/photo")->assertNotFound();
        $this->patchJson("/api/notes/{$id}", ['done' => true])->assertNotFound();
        $this->deleteJson("/api/notes/{$id}")->assertNotFound();
    }

    public function test_an_item_of_another_organisation_is_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/notes', ['kind' => 'taak', 'body' => 'Eigen taak'])->assertCreated()->json('id');
        $this->assertIsString($id);
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('notes')->where('id', $id)->update(['tenant_id' => $other->id]);
        $this->patchJson("/api/notes/{$id}", ['done' => true])->assertNotFound();
        $this->getJson('/api/notes')->assertJsonCount(0, 'open');
    }

    public function test_the_mobile_app_switched_off_closes_writing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['pwa' => false]])->assertOk();
        $this->postJson('/api/notes', ['kind' => 'taak', 'body' => 'x'])->assertStatus(409)->assertJsonPath('code', 'module_off');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('modules.pwa', false);
    }
}
