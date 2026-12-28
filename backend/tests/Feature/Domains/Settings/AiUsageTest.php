<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsage;
use App\Domains\Settings\AiUsageRecorder;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Beheer > AI-kosten: requests are logged with their cost, the screen sums them per function, model and user. */
final class AiUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_needs_beheer(): void
    {
        $this->getJson('/api/admin/ai-usage')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/admin/ai-usage')->assertForbidden();
        $this->get('/api/admin/ai-usage/export')->assertForbidden();
    }

    public function test_every_selectable_model_has_a_price(): void
    {
        foreach (array_keys(AiModels::SELECTABLE) as $model) {
            $this->assertArrayHasKey($model, AiModels::PRICES);
        }
        $this->assertArrayHasKey(AiModels::DEFAULT, AiModels::SELECTABLE);
        $this->assertArrayHasKey(AiModels::LIGHT, AiModels::SELECTABLE);
    }

    public function test_a_long_prompt_costs_more_where_the_model_has_a_second_price(): void
    {
        // 0.10 dollars per million up to 100 000 prompt tokens, 0.50 above; the cached part counts for the length.
        $this->assertSame(10_000, AiModels::costUsdMicro('claude-haiku-5-5', 100_000, 0));
        $this->assertSame(50_001, AiModels::costUsdMicro('claude-haiku-5-5', 100_001, 0));
        $this->assertSame(50_000, AiModels::costUsdMicro('claude-haiku-5-5', 90_000, 0, 100_000));
        $this->assertSame(800_000, AiModels::costUsdMicro(AiModels::DEFAULT, 200_000, 0));
    }

    public function test_the_cost_follows_the_price_of_the_model(): void
    {
        // 1M input at 4 and 1M output at 20 dollars: 24 dollars = 24 000 000 micro-dollars.
        $this->assertSame(24_000_000, AiModels::costUsdMicro('claude-opus-5-5', 1_000_000, 1_000_000));
        // An unknown model is priced like the default model.
        $this->assertSame(4_000_000, AiModels::costUsdMicro('claude-onbekend', 1_000_000, 0));
        $this->assertSame(['input' => 7, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0], AiUsageRecorder::tokensOf(['input_tokens' => 7, 'output_tokens' => -3]));
        $this->assertSame(['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0], AiUsageRecorder::tokensOf(null));
    }

    public function test_it_sums_the_period_and_groups_it(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $recorder = app(AiUsageRecorder::class);
        $recorder->record('plan_analyse', 'claude-opus-5-5', ['input' => 1_000_000, 'output' => 0], $admin->id);
        $recorder->record('inkoop_inlezen', 'claude-sonnet-5-5', ['input' => 1_000_000, 'output' => 100_000], $admin->id);

        $answer = $this->getJson('/api/admin/ai-usage')->assertOk();
        $this->assertSame(2, $answer->json('total.requests'));
        $this->assertEquals(7.0, $answer->json('total.cost_usd'));
        $this->assertSame(['Plan herkennen', 'Inkoopdocument inlezen'], array_column((array) $answer->json('by_feature'), 'label'));
        $this->assertSame($admin->name, $answer->json('by_user.0.label'));
        $this->assertSame(2, $answer->json('requests.total'));

        $this->assertSame(0, $this->getJson('/api/admin/ai-usage?from=2000-01-01&to=2000-01-02')->json('total.requests'));
        $this->getJson('/api/admin/ai-usage?from=morgen')->assertUnprocessable();
        $this->get('/api/admin/ai-usage/export')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="ai-kosten.xlsx"');
        $this->assertSame(2, AiUsage::query()->count());
    }

    public function test_another_organisation_does_not_show_up_and_a_period_follows_amsterdam_days(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $recorder = app(AiUsageRecorder::class);
        $recorder->record('plan_analyse', 'claude-opus-5-5', ['input' => 1_000_000, 'output' => 0], $admin->id);
        $recorder->record('plan_analyse', 'claude-opus-5-5', ['input' => 1_000_000, 'output' => 0], $admin->id);
        $foreign = AiUsage::query()->latest('created_at')->firstOrFail();
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('ai_usage')->where('id', $foreign->id)->update(['tenant_id' => $other->id]);
        // The other one is 23:30 UTC on 4 March = 00:30 on 5 March in Amsterdam.
        $mine = AiUsage::query()->sole();
        DB::table('ai_usage')->where('id', $mine->id)->update(['created_at' => '2026-03-04 23:30:00+00']);

        DB::table('ai_usage')->where('id', $foreign->id)->update(['created_at' => '2026-03-05 12:00:00+00']);

        $answer = $this->getJson('/api/admin/ai-usage?from=2026-03-05&to=2026-03-05');
        $this->assertSame(1, $answer->json('total.requests'));
        $this->assertSame('2026-03-05', $answer->json('from'));
        $this->assertSame('2026-03-05', $answer->json('to'));
        $this->assertSame(0, $this->getJson('/api/admin/ai-usage?from=2026-03-01&to=2026-03-04')->json('total.requests'));
    }
}
