<?php

namespace Tests\Feature\Domains\Status;

use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The progress list of the automatic first-start take-over and the --auto behaviour of the steps. */
final class TakeoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_see_the_progress(): void
    {
        $this->getJson('/api/admin/overname')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/overname')->assertForbidden();
    }

    public function test_steps_are_listed_in_order_and_turn_done_when_they_ran(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        (new Settings)->set('stockImport', ['at' => '2026-12-12T10:00:00+00:00', 'levels' => 42, 'note' => 'tekst']);

        $response = $this->getJson('/api/admin/overname')->assertOk();
        $steps = $response->json('steps');

        $this->assertIsArray($steps);
        $this->assertSame(['mail', 'instellingen', 'klanten', 'artikelen', 'artikelmedia', 'voorraad', 'inkoop', 'tellingen', 'webshop', 'webshop-inhoud', 'facturen', 'visma', 'factuurbetalingen', 'ai-koppeling', 'offertes', 'planner', 'werkorders', 'meldingen', 'nieuws', 'historie'], array_column($steps, 'key'));
        $this->assertSame(['waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'done', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting'], array_column($steps, 'state'));
        $response->assertJsonPath('steps.5.counts', ['levels' => 42])->assertJsonPath('steps.5.at', '2026-12-12T10:00:00+00:00');
    }

    public function test_a_step_without_counts_sends_an_empty_object_not_a_list(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        (new Settings)->set('vismaImport', ['at' => '2026-12-12T10:00:00+00:00']);

        $body = (string) $this->getJson('/api/admin/overname')->assertOk()->getContent();

        // The screen's schema accepts only an object; `[]` made it show "De server gaf een onverwacht antwoord".
        $this->assertStringNotContainsString('"counts":[]', $body);
        $this->assertStringContainsString('"key":"visma","label":"Visma-koppeling","state":"done","at":"2026-12-12T10:00:00+00:00","counts":{}', $body);
    }

    public function test_auto_without_an_old_database_does_nothing_and_does_not_fail(): void
    {
        config(['database.legacy_schema' => 'bestaat_niet']);

        foreach (['klanten:import-oud', 'artikelen:import-oud', 'offertes:import-oud'] as $command) {
            $this->assertSame(0, Artisan::call($command, ['--auto' => true]), $command);
        }
        $this->assertFalse((new Settings)->isStored('customersImport'));
        $this->assertFalse((new Settings)->isStored('articlesImport'));
    }

    public function test_a_failing_step_never_stops_the_start_and_is_tried_again_next_time(): void
    {
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::unprepared('CREATE SCHEMA oude_app_test; CREATE TABLE oude_app_test.tenants (id uuid PRIMARY KEY, parent_id uuid, environment text, created_at timestamptz)');

        foreach (['klanten:import-oud' => 'customersImport', 'artikelen:import-oud' => 'articlesImport'] as $command => $marker) {
            $this->assertSame(0, Artisan::call($command, ['--auto' => true]), $command);
            $this->assertFalse((new Settings)->isStored($marker), $command);
        }

        $this->actingAs(User::factory()->admin()->create());
        $response = $this->getJson('/api/admin/overname')->assertOk();
        $response->assertJsonPath('steps.2.state', 'failed')->assertJsonPath('steps.3.state', 'failed')->assertJsonPath('steps.4.state', 'waiting');
        $this->assertStringNotContainsString('SQL', (string) $response->getContent());
    }

    public function test_a_failure_note_that_cannot_be_written_never_throws(): void
    {
        DB::statement('drop table settings');

        $text = Takeover::failed('klanten', new \RuntimeException('kapot'));

        $this->assertSame('kapot', $text);
    }
}
