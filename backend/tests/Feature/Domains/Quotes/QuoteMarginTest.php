<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Quotes\QuoteMargin;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * The margin in the quote editor (ADR 0112): per line and in total after the discount, over the lines with a known
 * cost price; only with `nacalculatie` and the module Nacalculatie; never in the quote itself.
 */
final class QuoteMarginTest extends TestCase
{
    use RefreshDatabase;
    use StockTestHelpers;

    public function test_the_calculation_follows_the_old_rules_in_cents(): void
    {
        $lines = [
            ['section' => 'materiaal', 'code' => 'sp-01', 'description' => 'Sproeier', 'quantity_hundredths' => 200, 'unit' => 'st', 'unit_price_cents' => 1000],
            ['section' => 'arbeid', 'code' => null, 'description' => 'Aanleg', 'quantity_hundredths' => 150, 'unit' => 'uur', 'unit_price_cents' => 5000],
            ['section' => 'materiaal', 'code' => 'ONBEKEND', 'description' => 'Zonder prijs', 'quantity_hundredths' => 100, 'unit' => 'st', 'unit_price_cents' => 500],
            ['section' => 'materiaal', 'code' => 'SP-01', 'description' => 'Optie', 'quantity_hundredths' => 100, 'unit' => 'st', 'unit_price_cents' => 900, 'optional' => true, 'selected' => false],
        ];
        // Subtotal 2000 + 7500 + 500 = 10000; a discount of 10% makes the net total 9000: every line counts for 90%.
        $result = QuoteMargin::calculate($lines, 10000, 9000, ['SP-01' => 400], 3000, 2500);

        $this->assertSame(['cost_cents' => 800, 'margin_cents' => 1000, 'margin_bp' => 5556, 'low' => false], $result['lines'][0]['margin']);
        $this->assertSame(['cost_cents' => 4500, 'margin_cents' => 2250, 'margin_bp' => 3333, 'low' => false], $result['lines'][1]['margin']);
        $this->assertNull($result['lines'][2]['margin']);
        $this->assertFalse($result['lines'][3]['counted']);
        $this->assertSame(['Zonder prijs'], $result['unknown']);
        $this->assertSame([1800 + 6750, 5300, 3250, 3801, 2], [$result['revenue_cents'], $result['cost_cents'], $result['margin_cents'], $result['margin_bp'], $result['known_lines']]);
        $this->assertFalse($result['low']);

        $low = QuoteMargin::calculate($lines, 10000, 9000, ['SP-01' => 400], 3000, 5000);
        $this->assertTrue($low['low']);
        $this->assertTrue($low['lines'][1]['margin']['low'] ?? false);
        $none = QuoteMargin::calculate([$lines[2]], 500, 500, [], 0, 0);
        $this->assertSame([0, null, 0], [$none['revenue_cents'], $none['margin_bp'], $none['known_lines']]);
    }

    public function test_the_preview_carries_the_margin_of_the_draft(): void
    {
        $this->article('SP-01', 400);
        (new Settings)->set('quoting', ['hourly_cost_cents' => 3000, 'min_margin_bp' => 6000]);
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/quotes/preview', $this->draft())->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $response->assertJsonPath('subtotal_cents', 10000)
            ->assertJsonPath('margin.lines.0.margin.cost_cents', 800)
            ->assertJsonPath('margin.lines.0.margin.margin_cents', 1200)
            ->assertJsonPath('margin.lines.1.margin.cost_cents', 4500)
            ->assertJsonPath('margin.lines.2.margin', null)
            ->assertJsonPath('margin.revenue_cents', 2000 + 7500)
            ->assertJsonPath('margin.cost_cents', 5300)
            ->assertJsonPath('margin.min_margin_bp', 6000)
            ->assertJsonPath('margin.low', true)
            ->assertJsonPath('margin.unknown.0', 'Zonder prijs');
        $this->assertStringNotContainsString('cost_price', (string) $response->getContent());
    }

    public function test_the_preview_has_no_margin_without_the_right_or_the_module(): void
    {
        $this->article('SP-01', 400);
        $this->postJson('/api/quotes/preview', $this->draft())->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/quotes/preview', $this->draft())->assertForbidden();

        // Not a zero or an empty block: nothing at all that tells there is a margin (ADR 0168).
        $this->actingAs(User::factory()->withRights('offertes.bewerken', 'gegevens.projectbedragen')->create());
        $content = (string) $this->postJson('/api/quotes/preview', $this->draft())->assertOk()->assertJsonPath('subtotal_cents', 10000)->getContent();
        $this->assertStringNotContainsString('margin', $content);
        $this->assertStringNotContainsString('cost_cents', $content);

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/quotes/preview', ['lines' => 'geen'])->assertUnprocessable();
        $this->putJson('/api/admin/modules', ['flags' => ['nacalculatie' => false]])->assertOk();
        $this->postJson('/api/quotes/preview', $this->draft())->assertOk()->assertJsonMissingPath('margin');
    }

    public function test_a_quote_never_carries_the_margin_or_cost_prices(): void
    {
        $this->article('SP-01', 400);
        $this->actingAs(User::factory()->admin()->create());
        $created = $this->postJson('/api/quotes', $this->draft())->assertCreated();
        // The crew with its own cost is a separate block for the right Nacalculatie (ADR 0172, SensitiveDataTest).
        $quote = $created->json();
        $this->assertIsArray($quote);
        $quote = Arr::except($quote, ['installation.own_crew', 'installation.result.own_crew_result', 'installation.result.crew_prices']);
        $content = (string) json_encode($quote);

        $this->assertStringNotContainsString('margin', $content);
        $this->assertStringNotContainsString('cost_', $content);
        $this->assertStringNotContainsString('"400"', $content);
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(): array
    {
        return [
            'discount_type' => 'pct', 'discount_bp' => 0,
            'lines' => [
                ['code' => 'SP-01', 'description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1000, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Aanleg', 'quantity' => '1,5', 'unit' => 'uur', 'unit_price_cents' => 5000, 'vat_rate' => 21, 'section' => 'arbeid'],
                ['code' => 'ONBEKEND', 'description' => 'Zonder prijs', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 500, 'vat_rate' => 21, 'section' => 'materiaal'],
            ],
        ];
    }
}
