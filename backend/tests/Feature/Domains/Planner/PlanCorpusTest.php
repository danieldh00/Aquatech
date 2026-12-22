<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Planner\Plan;
use App\Domains\Planner\Recognition\PlanRecognition;
use App\Domains\Settings\Settings;
use App\Domains\Team\Role;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/**
 * Measuring corpus of the plan recognition (ADR 0118): with the setting on, an approved plan keeps its drawing
 * (encrypted) and the final plan; off = 409, other organisation = 404, wrong input = 400, no right = 403.
 */
final class PlanCorpusTest extends TestCase
{
    use RefreshDatabase;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    /**
     * @param  list<string>  $rights
     */
    private function user(array $rights = ['plannen.bewerken', 'plannen.goedkeuren']): User
    {
        $key = 'r'.count(Role::query()->get());
        $role = new Role;
        $role->forceFill(['key' => $key, 'name' => $key, 'kind' => 'medewerker', 'rights' => $rights, 'locked' => false, 'is_default' => false])->save();

        return User::factory()->withRole($key)->create();
    }

    private function plan(string $status = Plan::APPROVED, ?string $tenantId = null): Plan
    {
        $plan = new Plan;
        $plan->forceFill(['title' => 'Tuin', 'data' => ['areas' => []], 'review_status' => $status] + ($tenantId === null ? [] : ['tenant_id' => $tenantId]))->save();

        return $plan;
    }

    /**
     * @return array<string, mixed>
     */
    private function body(string $planId): array
    {
        return [
            'planId' => $planId, 'image' => 'data:image/png;base64,'.self::PNG,
            'final' => ['areas' => [['type' => 'lawn', 'points' => [['x' => 0, 'y' => 0], ['x' => 2, 'y' => 0], ['x' => 1, 'y' => 2.126]]]], 'elements' => [['kind' => 'source', 'x' => 1, 'y' => 1], ['kind' => 'pool', 'x' => 1, 'y' => 1]], 'metersPerPixel' => 0.05],
        ];
    }

    public function test_status_says_whether_the_corpus_is_on(): void
    {
        $this->actingAs($this->user());
        $this->getJson('/api/plan/status')->assertOk()->assertJsonPath('corpus', false);
        app(Settings::class)->set('planCorpus', true);
        $this->getJson('/api/plan/status')->assertOk()->assertJsonPath('corpus', true);
    }

    public function test_keeps_the_drawing_encrypted_and_replaces_it_at_a_new_approval(): void
    {
        $user = $this->user();
        $plan = $this->plan();
        app(Settings::class)->set('planCorpus', true);
        $this->actingAs($user)->postJson('/api/plan/corpus', $this->body($plan->id))->assertOk()->assertJson(['ok' => true]);
        $this->postJson('/api/plan/corpus', $this->body($plan->id))->assertOk();

        $row = PlanRecognition::query()->where('plan_id', $plan->id)->sole();
        $this->assertSame('plan', $row->source);
        $this->assertSame(2, $row->corpus_width);
        $this->assertSame(2, $row->corpus_height);
        $this->assertNotSame(self::PNG, $row->corpus_image);
        $this->assertStringStartsWith("\x89PNG", Crypt::decryptString((string) $row->corpus_image));
        $this->assertSame($user->id, $row->user_id);
        // Rounded to two decimals, an unknown element kind is left out.
        $this->assertSame(2.13, data_get($row->corpus_final, 'areas.0.points.2.y'));
        $elements = data_get($row->corpus_final, 'elements');
        $this->assertIsArray($elements);
        $this->assertCount(1, $elements);
        $this->assertSame(0.05, data_get($row->corpus_final, 'metersPerPixel'));
        $this->assertDatabaseHas('audit_log', ['event' => 'plan_corpus.saved']);
    }

    public function test_refuses_when_off_without_the_right_for_another_plan_and_for_bad_input(): void
    {
        $plan = $this->plan();
        $this->actingAs($this->user())->postJson('/api/plan/corpus', $this->body($plan->id))->assertStatus(409)->assertJsonPath('error', 'disabled');

        app(Settings::class)->set('planCorpus', true);
        $this->actingAs($this->user(['plannen.bewerken']))->postJson('/api/plan/corpus', $this->body($plan->id))->assertForbidden();

        $approver = $this->user();
        $this->actingAs($approver);
        $this->postJson('/api/plan/corpus', $this->body($this->plan(Plan::CONCEPT)->id))->assertNotFound();
        $this->postJson('/api/plan/corpus', $this->body('geen-uuid'))->assertNotFound();
        $foreign = $this->plan(Plan::APPROVED, Tenant::query()->create(['name' => 'Andere organisatie'])->id);
        $this->postJson('/api/plan/corpus', $this->body($foreign->id))->assertNotFound();

        $this->postJson('/api/plan/corpus', ['image' => 'data:image/gif;base64,AAAA'] + $this->body($plan->id))->assertStatus(400)->assertJsonPath('error', 'invalid_image');
        $this->postJson('/api/plan/corpus', ['image' => 'data:image/png;base64,AAAA'] + $this->body($plan->id))->assertStatus(400)->assertJsonPath('error', 'invalid_image');
        $this->postJson('/api/plan/corpus', ['final' => ['areas' => []]] + $this->body($plan->id))->assertStatus(400)->assertJsonPath('error', 'invalid_plan');
        $twoPoints = ['final' => ['areas' => [['type' => 'lawn', 'points' => [['x' => 0, 'y' => 0], ['x' => 1, 'y' => 0]]]]]] + $this->body($plan->id);
        $this->postJson('/api/plan/corpus', $twoPoints)->assertStatus(400)->assertJsonPath('error', 'invalid_plan');
        $outside = ['final' => ['areas' => [['type' => 'lawn', 'points' => [['x' => 0, 'y' => 0], ['x' => 500, 'y' => 0], ['x' => 1, 'y' => 2]]]]]] + $this->body($plan->id);
        $this->postJson('/api/plan/corpus', $outside)->assertStatus(400)->assertJsonPath('error', 'invalid_plan');
        $this->assertSame(0, PlanRecognition::query()->count());
    }

    public function test_needs_a_session_and_the_right_to_plan(): void
    {
        $this->postJson('/api/plan/corpus', [])->assertUnauthorized();
        $this->actingAs($this->user(['nieuws']))->postJson('/api/plan/corpus', [])->assertForbidden();
    }
}
