<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Quotes\QuoteTemplates;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The quote templates (ADR 0112): everyone with `offertes` chooses, only `beheer` saves and removes; the limits of the
 * old app (30 templates, 60 lines, a unique name) and the module switch.
 */
final class QuoteTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_needs_sign_in_and_the_right_offertes(): void
    {
        $this->getJson('/api/quotes/templates')->assertUnauthorized();
        $this->putJson('/api/quotes/templates', $this->payload('Gazon'))->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/quotes/templates')->assertForbidden();
        $this->putJson('/api/quotes/templates', $this->payload('Gazon'))->assertForbidden();
    }

    public function test_staff_choose_but_only_beheer_saves_and_removes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->putJson('/api/quotes/templates', $this->payload('Aanleg gazon'))->assertOk()->json('template.id');
        $this->assertIsString($id);

        $this->actingAs(User::factory()->withRights('offertes.bewerken')->create());
        $this->getJson('/api/quotes/templates')->assertOk()
            ->assertJsonPath('templates.0.name', 'Aanleg gazon')
            ->assertJsonPath('templates.0.lines.0.quantity', '2.5')
            ->assertJsonPath('templates.0.lines.0.unit_price_cents', 1250)
            ->assertJsonPath('templates.0.lines.1.optional', true);
        $this->putJson('/api/quotes/templates', $this->payload('Nog een'))->assertForbidden();
        $this->deleteJson('/api/quotes/templates/'.$id)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->deleteJson('/api/quotes/templates/'.$id)->assertOk()->assertJsonPath('templates', []);
        $this->deleteJson('/api/quotes/templates/'.$id)->assertNotFound();
        $this->assertSame([], (new QuoteTemplates(new Settings))->all());
    }

    public function test_the_same_name_replaces_and_needs_content(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->putJson('/api/quotes/templates', $this->payload('Gazon'))->assertOk()->json('template.id');
        $second = $this->putJson('/api/quotes/templates', ['template' => ['name' => 'GAZON', 'intro' => 'Nieuwe inleiding']])->assertOk();
        $second->assertJsonCount(1, 'templates')->assertJsonPath('template.id', $first)->assertJsonPath('templates.0.intro', 'Nieuwe inleiding');

        $this->putJson('/api/quotes/templates', ['template' => ['name' => 'Leeg']])->assertUnprocessable()->assertJsonValidationErrors('template');
        $this->putJson('/api/quotes/templates', ['template' => ['intro' => 'x']])->assertUnprocessable()->assertJsonValidationErrors('template.name');
        $this->putJson('/api/quotes/templates', [])->assertUnprocessable();
    }

    public function test_the_limits_of_the_old_app_hold(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $lines = array_fill(0, QuoteTemplates::MAX_LINES + 1, ['description' => 'Regel', 'quantity' => '1', 'unit_price_cents' => 100, 'vat_rate' => 21, 'section' => 'overig']);
        $this->putJson('/api/quotes/templates', ['template' => ['name' => 'Te lang', 'lines' => $lines]])->assertUnprocessable()->assertJsonValidationErrors('template.lines');
        $this->putJson('/api/quotes/templates', ['template' => ['name' => 'Goed', 'lines' => array_slice($lines, 0, QuoteTemplates::MAX_LINES)]])->assertOk();

        for ($index = 1; $index < QuoteTemplates::MAX_TEMPLATES; $index++) {
            $this->putJson('/api/quotes/templates', ['template' => ['name' => 'Sjabloon '.$index, 'intro' => 'tekst']])->assertOk();
        }
        $this->putJson('/api/quotes/templates', ['template' => ['name' => 'Een te veel', 'intro' => 'tekst']])->assertUnprocessable()->assertJsonValidationErrors('template');
        $this->putJson('/api/quotes/templates', ['template' => ['name' => 'sjabloon 1', 'intro' => 'andere tekst']])->assertOk();
        $this->getJson('/api/quotes/templates')->assertJsonCount(QuoteTemplates::MAX_TEMPLATES, 'templates');
    }

    public function test_saving_is_refused_while_the_module_is_off_but_reading_keeps_working(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/quotes/templates', $this->payload('Gazon'))->assertOk();
        $this->putJson('/api/admin/modules', ['flags' => ['offertesjablonen' => false]])->assertOk();

        $this->putJson('/api/quotes/templates', $this->payload('Tuin'))->assertStatus(409)->assertJsonPath('code', 'module_off');
        $this->getJson('/api/quotes/templates')->assertOk()->assertJsonCount(1, 'templates');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $name): array
    {
        return ['template' => [
            'name' => $name, 'intro' => 'Inleiding', 'terms' => 'Voorwaarden',
            'lines' => [
                ['code' => 'SP-01', 'description' => 'Sproeier', 'quantity' => '2,5', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal', 'note' => 'intern wordt genegeerd'],
                ['description' => 'Aanleg', 'quantity' => '3', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid', 'optional' => true],
            ],
        ]];
    }
}
