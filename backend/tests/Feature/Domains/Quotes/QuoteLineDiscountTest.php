<?php

namespace Tests\Feature\Domains\Quotes;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakesPdok;
use Tests\Support\PdfText;
use Tests\TestCase;

/**
 * The discount per quote line (Melding: TAK-0079): stored with the line, the unit price stays gross, totals and the PDF
 * follow the net price, the invoice made from the quote carries the net price.
 */
final class QuoteLineDiscountTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
    }

    public function test_a_line_discount_changes_the_line_and_the_totals_and_keeps_the_gross_price(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $response = $this->postJson('/api/quotes', $this->draft())->assertCreated();
        $response->assertJsonPath('lines.0.unit_price_cents', 6122)
            ->assertJsonPath('lines.0.discount_type', 'pct')
            ->assertJsonPath('lines.0.discount_bp', 1000)
            ->assertJsonPath('lines.0.net_unit_price_cents', 5510)
            ->assertJsonPath('lines.0.amount_cents', 55100)
            ->assertJsonPath('lines.1.discount_type', 'amount')
            ->assertJsonPath('lines.1.net_unit_price_cents', 5000)
            ->assertJsonPath('lines.1.amount_cents', 5000)
            ->assertJsonPath('lines.2.net_unit_price_cents', 2000)
            // 551,00 + 50,00 + 20,00 = 621,00; the quote discount of 10% comes after the line discounts.
            ->assertJsonPath('subtotal_cents', 62100)
            ->assertJsonPath('discount_total_cents', 6210)
            ->assertJsonPath('excl_cents', 55890);
    }

    public function test_the_preview_and_the_margin_use_the_net_price(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/quotes/preview', $this->draft())->assertOk()
            ->assertJsonPath('lines.0.amount_cents', 55100)
            ->assertJsonPath('subtotal_cents', 62100);
    }

    public function test_wrong_discount_values_give_422_and_a_fixed_amount_is_cut_to_the_price(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $line = ['description' => 'X', 'quantity' => '1', 'unit_price_cents' => 500, 'vat_rate' => 21, 'section' => 'materiaal'];
        $this->postJson('/api/quotes', [...$this->draft(), 'lines' => [[...$line, 'discount_type' => 'iets']]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.discount_type');
        $this->postJson('/api/quotes', [...$this->draft(), 'lines' => [[...$line, 'discount_type' => 'pct', 'discount_bp' => 10001]]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.discount_bp');
        $this->postJson('/api/quotes', [...$this->draft(), 'discount_bp' => 0, 'lines' => [[...$line, 'discount_type' => 'amount', 'discount_cents' => 900]]])->assertCreated()
            ->assertJsonPath('lines.0.net_unit_price_cents', 0)->assertJsonPath('lines.0.amount_cents', 0);
    }

    public function test_the_pdf_shows_the_discount_columns_only_when_a_line_has_a_discount(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $withDiscount = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $plain = $this->draft();
        $plain['lines'] = [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 1000, 'vat_rate' => 21, 'section' => 'materiaal']];
        $withoutDiscount = $this->id($this->postJson('/api/quotes', $plain)->assertCreated());

        $text = fn (string $id): array => explode("\n", PdfText::of((string) $this->get('/api/quotes/'.$id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent()));
        $this->assertSame([], array_diff(['Korting', 'Netto', '10%'], $text($withDiscount)));
        $this->assertStringContainsString('55,10', implode(' ', $text($withDiscount)));
        $this->assertSame([], array_intersect(['Korting', 'Netto'], $text($withoutDiscount)));
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(): array
    {
        return [
            'title' => 'Korting per regel',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'discount_type' => 'pct', 'discount_bp' => 1000,
            'lines' => [
                ['description' => 'PVC filterbuis', 'quantity' => '10', 'unit' => 'st', 'unit_price_cents' => 6122, 'vat_rate' => 21, 'section' => 'materiaal', 'discount_type' => 'pct', 'discount_bp' => 1000],
                ['description' => 'Pomp', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'materiaal', 'discount_type' => 'amount', 'discount_cents' => 500],
                ['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 2000, 'vat_rate' => 21, 'section' => 'arbeid'],
            ],
        ];
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function id($response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
