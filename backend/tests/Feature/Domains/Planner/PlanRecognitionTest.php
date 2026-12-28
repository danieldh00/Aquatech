<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Planner\Plan;
use App\Domains\Planner\Recognition\PlanRecognition;
use App\Domains\Planner\Recognition\PlanRecognizer;
use App\Domains\Planner\Recognition\RecognitionFailed;
use App\Domains\Planner\Recognition\RecognitionPrompt;
use App\Domains\Settings\Settings;
use App\Domains\Team\Role;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reading a plan with the AI and learning colours (ADR 0078): own key, daily ceiling, stored answer for the same
 * drawing, colour counts once per recognition and for approved plans only with plannen.goedkeuren.
 */
final class PlanRecognitionTest extends TestCase
{
    use RefreshDatabase;

    private const string IMAGE = 'data:image/png;base64,iVBORw0KGgo=';

    /** Number of calls that reached the fake AI service. */
    private int $calls = 0;

    private ?RecognitionFailed $failure = null;

    /** @var array<string, mixed> Parts of the fake answer that a test replaces. */
    private array $changes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(PlanRecognizer::class, new class($test) implements PlanRecognizer
        {
            public function __construct(private readonly PlanRecognitionTest $test) {}

            public function recognize(string $apiKey, string $model, string $mediaType, string $base64, int $width, int $height): array
            {
                return $this->test->fakeAnswer($apiKey, $model, $mediaType);
            }
        });
    }

    /**
     * @return array{answer: array<mixed>, model: string}
     */
    public function fakeAnswer(string $apiKey, string $model, string $mediaType): array
    {
        $this->calls++;
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $this->assertSame('sk-ant-test-0000000000000000', $apiKey);
        $this->assertSame('image/png', $mediaType);

        return ['model' => $model, 'answer' => [
            'scale' => ['method' => 'maatvoering', 'evidence' => '10 m', 'confidence' => 'hoog', 'x1' => 0, 'y1' => 0, 'x2' => 100, 'y2' => 0, 'length_m' => 10],
            'areas' => [
                ['type' => 'lawn', 'name' => 'Gazon', 'points' => [['x' => 0, 'y' => 0], ['x' => 500, 'y' => 0], ['x' => 80, 'y' => -5]]],
                ['type' => 'pool', 'name' => 'Onbekend', 'points' => [['x' => 0, 'y' => 0], ['x' => 1, 'y' => 0], ['x' => 1, 'y' => 1]]],
            ],
            'elements' => [['kind' => 'source', 'x' => 10, 'y' => 10, 'reason' => 'kraan']],
            'notes' => '',
            ...$this->changes,
        ]];
    }

    /**
     * @param  list<string>  $rights
     */
    private function user(array $rights = ['plannen.bewerken']): User
    {
        $key = 'r'.count(Role::query()->get());
        $role = new Role;
        $role->forceFill(['key' => $key, 'name' => $key, 'kind' => 'medewerker', 'rights' => $rights, 'locked' => false, 'is_default' => false])->save();

        return User::factory()->withRole($key)->create();
    }

    private function withKey(int $limit = 30): void
    {
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiDailyLimit', $limit);
    }

    /**
     * @return array<string, mixed>
     */
    private static function samples(): array
    {
        return ['v' => 1, 'bins' => ['12' => [5, 0, 0, 0, 0, 1]]];
    }

    public function test_status_says_whether_the_ai_is_available(): void
    {
        $this->actingAs($this->user());
        $this->getJson('/api/plan/status')->assertOk()->assertJson(['available' => false, 'remainingToday' => 30]);
        $this->withKey(5);
        $this->getJson('/api/plan/status')->assertOk()->assertJson(['available' => true, 'remainingToday' => 5]);
    }

    public function test_reads_a_plan_and_gives_the_stored_answer_for_the_same_drawing(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $this->withKey();

        $first = $this->postJson('/api/plan/analyze', ['image' => self::IMAGE, 'width' => 200, 'height' => 100])->assertOk()
            ->assertJsonCount(1, 'areas')->assertJsonPath('areas.0.points.1.x', 200)->assertJsonPath('areas.0.points.2.y', 0)
            ->assertJsonPath('scale.metersPerPixel', 0.1)->assertJsonPath('elements.0.kind', 'source')
            ->assertJsonPath('recognition.cached', false);
        $this->postJson('/api/plan/analyze', ['image' => self::IMAGE, 'width' => 200, 'height' => 100])->assertOk()
            ->assertJsonPath('recognition.cached', true)->assertJsonPath('recognition.id', $first->json('recognition.id'));
        $this->assertSame(1, $this->calls);
        $this->postJson('/api/plan/analyze', ['image' => self::IMAGE, 'width' => 200, 'height' => 100, 'fresh' => true])->assertOk()
            ->assertJsonPath('recognition.cached', false);
        $this->assertSame(2, $this->calls);
        $this->getJson('/api/plan/status')->assertJsonPath('remainingToday', 28);
    }

    public function test_a_drawing_without_a_measure_gives_no_scale_but_keeps_the_ratio(): void
    {
        $this->actingAs($this->user());
        $this->withKey();
        $body = ['image' => self::IMAGE, 'width' => 200, 'height' => 100, 'fresh' => true];

        $this->changes = ['scale' => null, 'scale_ratio' => 100];
        $this->postJson('/api/plan/analyze', $body)->assertOk()->assertJsonPath('scale.metersPerPixel', null)
            ->assertJsonPath('scale.method', null)->assertJsonPath('scale.ratio', 100)->assertJsonCount(1, 'areas');
        // Not a scale of a garden plan.
        $this->changes = ['scale' => null, 'scale_ratio' => 2];
        $this->postJson('/api/plan/analyze', $body)->assertOk()->assertJsonPath('scale.ratio', null);
        // Values outside the schema are not stored: unknown words become empty, points stay on the image.
        $this->changes = ['scale' => ['method' => 'gok', 'evidence' => '', 'confidence' => 'zeker', 'x1' => -50, 'y1' => 0, 'x2' => 900, 'y2' => 0, 'length_m' => INF]];
        $this->postJson('/api/plan/analyze', $body)->assertOk()->assertJsonPath('scale.method', null)->assertJsonPath('scale.confidence', null)
            ->assertJsonPath('scale.reference', ['x1' => 0, 'y1' => 0, 'x2' => 200, 'y2' => 0, 'lengthM' => 10000])
            ->assertJsonPath('scale.metersPerPixel', null);
    }

    public function test_a_scale_line_outside_the_image_or_an_absurd_length_gives_no_scale(): void
    {
        $line = ['method' => 'maatvoering', 'evidence' => '10 m', 'confidence' => 'hoog', 'x1' => 0, 'y1' => 0, 'x2' => 200, 'y2' => 0, 'length_m' => 10];
        $scale = static fn (array $changes): mixed => RecognitionPrompt::validate(['scale' => [...$line, ...$changes]], 200, 100)['scale']['metersPerPixel'];

        $this->assertSame(0.05, $scale([]));
        $this->assertSame(0.05, $scale(['x2' => 203]), 'A few pixels past the edge is rounding.');
        $this->assertNull($scale(['x1' => -50]));
        $this->assertNull($scale(['x2' => 900]));
        $this->assertNull($scale(['length_m' => 20000]));
    }

    public function test_refuses_without_key_when_switched_off_at_the_ceiling_and_for_a_wrong_image(): void
    {
        $this->actingAs($this->user());
        $body = ['image' => self::IMAGE, 'width' => 200, 'height' => 100];
        $this->postJson('/api/plan/analyze', $body)->assertStatus(409)->assertJsonPath('error', 'not_configured');
        $this->postJson('/api/plan/analyze', [...$body, 'image' => 'data:image/gif;base64,AAAA'])->assertStatus(400)->assertJsonPath('error', 'invalid_image');
        $this->postJson('/api/plan/analyze', [...$body, 'width' => 9000])->assertStatus(400);

        $this->withKey(1);
        $this->postJson('/api/plan/analyze', $body)->assertOk();
        $this->postJson('/api/plan/analyze', [...$body, 'fresh' => true])->assertStatus(429)->assertJsonPath('error', 'daily_limit');

        app(Settings::class)->set('aiEnabled', false);
        $this->postJson('/api/plan/analyze', $body)->assertStatus(409)->assertJsonPath('error', 'disabled');
        $this->assertSame(1, $this->calls);
    }

    public function test_the_hourly_limit_per_address_skips_stored_answers(): void
    {
        $this->actingAs($this->user());
        $this->withKey();
        app(Settings::class)->set('aiHourlyPerIp', 1);
        $body = ['image' => self::IMAGE, 'width' => 200, 'height' => 100];

        $this->postJson('/api/plan/analyze', $body)->assertOk();
        // The stored answer costs nothing and is not limited.
        $this->postJson('/api/plan/analyze', $body)->assertOk()->assertJsonPath('recognition.cached', true);
        $this->postJson('/api/plan/analyze', [...$body, 'fresh' => true])->assertStatus(429)->assertJsonPath('error', 'hourly_limit');
        $this->assertSame(1, $this->calls);
        // Another address has its own count.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->postJson('/api/plan/analyze', [...$body, 'fresh' => true])->assertOk();
    }

    public function test_an_error_of_the_ai_service_comes_back_readable(): void
    {
        $this->actingAs($this->user());
        $this->withKey();
        $before = $this->getJson('/api/plan/status')->json('remainingToday');
        $this->assertIsInt($before);
        $this->failure = new RecognitionFailed('no_credit', 'Het API-tegoed bij Anthropic is op.', 402);
        $this->postJson('/api/plan/analyze', ['image' => self::IMAGE, 'width' => 10, 'height' => 10])
            ->assertStatus(402)->assertJsonPath('error', 'no_credit');
        $this->assertSame(0, PlanRecognition::query()->count());
        // Nothing was read: the recognition of today comes back.
        $this->getJson('/api/plan/status')->assertJsonPath('remainingToday', $before);

        // A refusal was read (and paid): it counts.
        $this->failure = new RecognitionFailed('refusal', 'De AI-dienst wilde deze afbeelding niet verwerken.');
        $this->postJson('/api/plan/analyze', ['image' => self::IMAGE, 'width' => 10, 'height' => 10])->assertStatus(502);
        $this->getJson('/api/plan/status')->assertJsonPath('remainingToday', $before - 1);

        // Broken base64 is refused before the AI.
        $this->postJson('/api/plan/analyze', ['image' => 'data:image/png;base64,@@@@', 'width' => 10, 'height' => 10])->assertStatus(400);
    }

    public function test_learns_once_per_recognition_and_from_approved_plans(): void
    {
        $user = $this->user();
        $other = $this->user();
        $this->actingAs($user);
        $this->withKey();
        $id = $this->postJson('/api/plan/analyze', ['image' => self::IMAGE, 'width' => 200, 'height' => 100])->json('recognition.id');

        $this->actingAs($other)->postJson('/api/plan/learn', ['recognitionId' => $id, 'samples' => self::samples()])->assertNotFound();
        $this->actingAs($user)->postJson('/api/plan/learn', ['recognitionId' => $id, 'samples' => ['v' => 1, 'bins' => ['99999' => [1, 0, 0, 0, 0, 0]]]])->assertStatus(400);
        $this->postJson('/api/plan/learn', ['recognitionId' => $id, 'samples' => self::samples()])->assertOk();
        $this->postJson('/api/plan/learn', ['recognitionId' => $id, 'samples' => self::samples()])->assertNotFound();
        $this->getJson('/api/plan/learned')->assertOk()->assertJson(['v' => 1, 'examples' => 1, 'bins' => ['12' => [5, 0, 0, 0, 0, 1]]]);

        $plan = new Plan;
        $plan->forceFill(['owner_id' => $user->id, 'title' => 'Tuin', 'data' => ['areas' => []], 'review_status' => Plan::APPROVED])->save();
        $this->postJson('/api/plan/learn', ['planId' => $plan->id, 'samples' => self::samples()])->assertForbidden();
        $approver = $this->user(['plannen.bewerken', 'plannen.goedkeuren']);
        $this->actingAs($approver)->postJson('/api/plan/learn', ['planId' => $plan->id, 'samples' => self::samples()])->assertOk();
        $this->postJson('/api/plan/learn', ['planId' => $plan->id, 'samples' => self::samples()])->assertOk();
        // An approved plan counts twice; a second approval replaces the first.
        $this->getJson('/api/plan/learned')->assertJson(['examples' => 2, 'bins' => ['12' => [15, 0, 0, 0, 0, 3]]]);
    }

    public function test_never_uses_a_recognition_or_plan_of_another_organisation(): void
    {
        $user = $this->user(['plannen.bewerken', 'plannen.goedkeuren']);
        $foreignTenant = Tenant::query()->create(['name' => 'Andere organisatie']);
        $recognition = new PlanRecognition;
        $recognition->forceFill(['tenant_id' => $foreignTenant->id, 'user_id' => $user->id, 'source' => 'ai', 'image_hash' => 'x', 'result' => ['areas' => []]])->save();
        $plan = new Plan;
        $plan->forceFill(['tenant_id' => $foreignTenant->id, 'title' => 'Plan van een ander', 'data' => ['areas' => []], 'review_status' => Plan::APPROVED])->save();

        $this->actingAs($user);
        $this->postJson('/api/plan/learn', ['recognitionId' => $recognition->id, 'samples' => self::samples()])->assertNotFound();
        $this->postJson('/api/plan/learn', ['planId' => $plan->id, 'samples' => self::samples()])->assertNotFound();
        $this->getJson('/api/plan/learned')->assertJson(['examples' => 0]);
    }

    public function test_needs_a_session_the_right_and_the_module(): void
    {
        $this->getJson('/api/plan/status')->assertUnauthorized();
        $this->postJson('/api/plan/analyze', [])->assertUnauthorized();
        $this->actingAs($this->user(['nieuws']));
        $this->getJson('/api/plan/status')->assertForbidden();
        $this->postJson('/api/plan/learn', [])->assertForbidden();
    }
}
