<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'sk-ant-test-0123456789-abcd';

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/admin/settings')->assertUnauthorized();
        $this->putJson('/api/admin/settings', ['debugMode' => true])->assertUnauthorized();
    }

    public function test_user_without_beheer_gets_403(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->getJson('/api/admin/settings')->assertForbidden();
        $this->putJson('/api/admin/settings', ['debugMode' => true])->assertForbidden();
        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_a_single_setting_has_no_route_of_its_own(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/settings/anthropicApiKey')->assertNotFound();
    }

    public function test_overview_has_defaults_and_limits(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/settings')->assertOk();

        $response->assertJsonPath('data.aiDailyLimit', [
            'type' => 'int', 'value' => 30, 'default' => 30, 'set' => false, 'hint' => null, 'min' => 0, 'max' => 500, 'options' => [],
        ]);
        $response->assertJsonPath('data.aiModel.value', AiModels::DEFAULT)
            ->assertJsonPath('data.aiModel.options.1', ['value' => AiModels::LIGHT, 'label' => AiModels::SELECTABLE[AiModels::LIGHT]])
            ->assertJsonPath('data.relatedAiModel.value', AiModels::LIGHT)
            ->assertJsonPath('data.anthropicApiKey', ['type' => 'secret', 'value' => null, 'default' => null, 'set' => false, 'hint' => null, 'min' => 20, 'max' => 500, 'options' => []])
            ->assertJsonPath('data.appPublicUrl.value', '')
            ->assertJsonMissingPath('data.modules')
            ->assertJsonMissingPath('data.theme')
            ->assertJsonMissingPath('data.documentLayout');
    }

    public function test_update_rejects_wrong_input_with_422_and_changes_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/admin/settings', ['onbekend' => true])->assertUnprocessable()->assertJsonValidationErrors('onbekend');
        $this->putJson('/api/admin/settings', ['modules' => ['nieuws' => false]])->assertUnprocessable()->assertJsonValidationErrors('modules');
        $this->putJson('/api/admin/settings', ['debugMode' => 'ja'])->assertUnprocessable()->assertJsonValidationErrors('debugMode');
        $this->putJson('/api/admin/settings', ['debugMode' => 1])->assertUnprocessable()->assertJsonValidationErrors('debugMode');
        $this->putJson('/api/admin/settings', ['aiDailyLimit' => '40'])->assertUnprocessable()->assertJsonValidationErrors('aiDailyLimit');
        $this->putJson('/api/admin/settings', ['aiDailyLimit' => 501])->assertUnprocessable()->assertJsonValidationErrors('aiDailyLimit');
        $this->putJson('/api/admin/settings', ['auditRetentionDays' => 29])->assertUnprocessable()->assertJsonValidationErrors('auditRetentionDays');
        $this->putJson('/api/admin/settings', ['aiModel' => 'gpt-9'])->assertUnprocessable()->assertJsonValidationErrors('aiModel');
        $this->putJson('/api/admin/settings', ['appPublicUrl' => 'http://hub.example.com'])->assertUnprocessable()->assertJsonValidationErrors('appPublicUrl');
        $this->putJson('/api/admin/settings', ['appPublicUrl' => 'https://user:pw@hub.example.com'])->assertUnprocessable()->assertJsonValidationErrors('appPublicUrl');
        $this->putJson('/api/admin/settings', ['anthropicApiKey' => 'te-kort'])->assertUnprocessable()->assertJsonValidationErrors('anthropicApiKey');
        $this->putJson('/api/admin/settings', ['anthropicApiKey' => ['x']])->assertUnprocessable()->assertJsonValidationErrors('anthropicApiKey');
        // All or nothing: a valid value next to a wrong one is not stored either.
        $this->putJson('/api/admin/settings', ['debugMode' => true, 'aiHourlyPerIp' => 0])->assertUnprocessable();

        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_update_stores_values_and_writes_the_audit_log_without_values(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->putJson('/api/admin/settings', [
            'debugMode' => true,
            'aiDailyLimit' => 120,
            'aiModel' => 'claude-haiku-5-5',
            'appPublicUrl' => 'https://Hub.Example.com/app',
            'anthropicApiKey' => '  '.self::KEY.'  ',
        ])->assertOk();

        $response->assertJsonPath('data.debugMode.value', true)
            ->assertJsonPath('data.debugMode.set', true)
            ->assertJsonPath('data.aiDailyLimit.value', 120)
            ->assertJsonPath('data.aiModel.value', 'claude-haiku-5-5')
            ->assertJsonPath('data.appPublicUrl.value', 'https://hub.example.com/app/')
            ->assertJsonPath('data.anthropicApiKey.set', true)
            ->assertJsonPath('data.anthropicApiKey.hint', '…abcd')
            ->assertJsonPath('data.anthropicApiKey.value', null);
        $this->assertStringNotContainsString(self::KEY, (string) $response->getContent());

        $entry = AuditEntry::query()->where('event', 'settings.updated')->where('user_id', $admin->id)->sole();
        $this->assertSame(['keys' => 'debugMode,aiDailyLimit,aiModel,appPublicUrl,anthropicApiKey'], $entry->context);

        $this->assertSame(self::KEY, app(Settings::class)->string('anthropicApiKey'));
        $stored = DB::table('settings')->where('key', 'anthropicApiKey')->value('value');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString(self::KEY, $stored);
    }

    public function test_an_empty_secret_or_address_removes_the_stored_value(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/settings', ['anthropicApiKey' => self::KEY, 'appPublicUrl' => 'http://localhost:8000'])
            ->assertOk()
            ->assertJsonPath('data.appPublicUrl.value', 'http://localhost:8000/');

        $this->putJson('/api/admin/settings', ['anthropicApiKey' => '', 'appPublicUrl' => ''])
            ->assertOk()
            ->assertJsonPath('data.anthropicApiKey.set', false)
            ->assertJsonPath('data.appPublicUrl.value', '')
            ->assertJsonPath('data.appPublicUrl.set', false);
        $this->assertSame(0, DB::table('settings')->count());
    }

    public function test_settings_of_another_organisation_are_not_read(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/settings', ['aiDailyLimit' => 99])->assertOk();
        DB::table('settings')->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->getJson('/api/admin/settings')->assertOk()->assertJsonPath('data.aiDailyLimit.value', 30);
    }
}
