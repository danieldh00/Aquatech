<?php

namespace Tests\Feature\Domains\Status;

use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The list of what the one-time take-over from the old app recorded (the import commands are gone, TAK-0203). */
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
}
