<?php

namespace Tests\Feature\Domains\StockCounts;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\Settings;
use App\Domains\StockCounts\StockCountLine;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\PdfText;
use Tests\TestCase;

/**
 * The count report (JSON for the Excel file) and the two PDF documents of a count (statement and blank form).
 */
final class CountDocumentsTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_guest_gets_401(): void
    {
        $id = (string) Str::uuid7();

        $this->getJson("/api/stock-counts/{$id}/report")->assertUnauthorized();
        $this->getJson("/api/stock-counts/{$id}/report.xlsx")->assertUnauthorized();
        $this->getJson("/api/stock-counts/{$id}/statement.pdf")->assertUnauthorized();
        $this->getJson("/api/stock-counts/{$id}/form.pdf")->assertUnauthorized();
    }

    public function test_counters_without_the_stock_right_get_403(): void
    {
        $id = (string) Str::uuid7();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());

        $this->getJson("/api/stock-counts/{$id}/report")->assertForbidden();
        $this->getJson("/api/stock-counts/{$id}/report.xlsx")->assertForbidden();
        $this->getJson("/api/stock-counts/{$id}/statement.pdf")->assertForbidden();
        $this->getJson("/api/stock-counts/{$id}/form.pdf")->assertForbidden();
    }

    public function test_unknown_count_and_count_of_another_organisation_are_404(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $id = (string) Str::uuid7();
        $this->getJson("/api/stock-counts/{$id}/report")->assertNotFound();
        $this->getJson("/api/stock-counts/{$id}/report.xlsx")->assertNotFound();
        $this->getJson("/api/stock-counts/{$id}/statement.pdf")->assertNotFound();
        $this->getJson("/api/stock-counts/{$id}/form.pdf")->assertNotFound();

        $count = $this->startCount();
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('stock_count_lines')->where('count_id', $count)->update(['tenant_id' => $other]);
        DB::table('stock_counts')->where('id', $count)->update(['tenant_id' => $other]);

        $this->getJson("/api/stock-counts/{$count}/report")->assertNotFound();
        $this->getJson("/api/stock-counts/{$count}/report.xlsx")->assertNotFound();
        $this->getJson("/api/stock-counts/{$count}/statement.pdf")->assertNotFound();
        $this->getJson("/api/stock-counts/{$count}/form.pdf")->assertNotFound();
    }

    public function test_options_are_validated(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $count = $this->startCount();

        $this->getJson("/api/stock-counts/{$count}/statement.pdf?only=alles")->assertUnprocessable()->assertJsonValidationErrors('only');
        $this->getJson("/api/stock-counts/{$count}/form.pdf?location=".str_repeat('x', 61))->assertUnprocessable()->assertJsonValidationErrors('location');
    }

    public function test_report_holds_lines_totals_and_every_input(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $this->actingAs($user);
        $counted = $this->article('A.1', 100);
        $this->article('B.1', 200);
        $this->receive($counted, '10', 100);
        $count = $this->startCount();
        $line = $this->lineId($count, 'A.1');
        $this->travel(1)->seconds();
        $this->postJson("/api/stock-counts/{$count}/lines/{$line}/count", ['quantity' => '8', 'client_id' => 'client-0001'])->assertOk();
        $this->travel(1)->seconds();
        $this->postJson("/api/stock-counts/{$count}/lines/{$line}/count", ['quantity' => '9', 'client_id' => 'client-0002'])->assertOk();

        $report = $this->getJson("/api/stock-counts/{$count}/report")->assertOk()
            ->assertJsonPath('totals.counted', 1)->assertJsonPath('totals.with_difference', 1)->assertJsonCount(2, 'lines')
            ->assertJsonPath('lines.0.code', 'A.1')->assertJsonPath('lines.0.difference', '-1')->assertJsonPath('lines.0.difference_cents', -100)
            ->assertJsonCount(2, 'entries')->assertJsonPath('entries.0.quantity', '8')->assertJsonPath('entries.1.quantity', '9')
            ->assertJsonPath('entries.1.code', 'A.1');
        $this->assertSame($user->name, $report->json('entries.1.counted_by'));

        $file = $this->get("/api/stock-counts/{$count}/report.xlsx")->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $table = (new XlsxReader)->read($file->getContent() ?: '');
        $this->assertSame(['Onderdeel', 'Waarde'], $table['headers']);
        $this->assertTrue(AuditEntry::query()->where('event', 'stock_count.report')->where('user_id', $user->id)->exists());
    }

    public function test_statement_pdf_shows_totals_and_differences(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $this->actingAs($user);
        $counted = $this->article('A.1', 100);
        $this->article('B.1', 200);
        $this->receive($counted, '10', 100);
        $count = $this->startCount();
        $this->travel(1)->seconds();
        $this->postJson("/api/stock-counts/{$count}/lines/".$this->lineId($count, 'A.1').'/count', ['quantity' => '8', 'client_id' => 'client-0001'])->assertOk();

        $response = $this->get("/api/stock-counts/{$count}/statement.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename="Telstaat ', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $text = PdfText::of($response->getContent() ?: '');
        $this->assertStringContainsString('Telstaat', $text);
        $this->assertStringContainsString('A.1', $text);
        $this->assertStringContainsString('B.1', $text);
        $this->assertStringContainsString('-2', $text);

        $differences = PdfText::of($this->get("/api/stock-counts/{$count}/statement.pdf?only=differences")->assertOk()->getContent() ?: '');
        $this->assertStringContainsString('Alleen regels met een verschil.', $differences);
        $this->assertStringContainsString('A.1', $differences);
        $this->assertStringNotContainsString('B.1', $differences);
        $this->assertTrue(AuditEntry::query()->where('event', 'stock_count.statement')->where('user_id', $user->id)->exists());
    }

    public function test_form_pdf_is_blind_and_can_be_limited_to_a_location(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article('A.1', 100);
        $this->receive($article, '10', 100);
        $count = $this->startCount();
        DB::table('stock_count_lines')->where('count_id', $count)->update(['location' => 'Rek 1']);

        $response = $this->get("/api/stock-counts/{$count}/form.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $text = PdfText::of($response->getContent() ?: '');
        $this->assertStringContainsString('Telformulier', $text);
        $this->assertStringContainsString('Rek 1', $text);
        $this->assertStringContainsString('A.1', $text);
        $this->assertStringNotContainsString('€', $text);

        $empty = PdfText::of($this->get("/api/stock-counts/{$count}/form.pdf?location=Rek%209")->assertOk()->getContent() ?: '');
        $this->assertStringContainsString('Geen artikelen op deze locatie.', $empty);
        $this->assertStringNotContainsString('A.1', $empty);
        $this->assertTrue(AuditEntry::query()->where('event', 'stock_count.form')->exists());
    }

    public function test_statement_follows_the_document_layout(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->article('A.1', 100);
        $count = $this->startCount();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'Tuin & Water BV', 'kvk' => '12345678', 'vatNumber' => 'NL001234567B01']);

        $text = PdfText::of($this->get("/api/stock-counts/{$count}/statement.pdf")->assertOk()->getContent() ?: '');

        $this->assertStringContainsString('Tuin & Water BV', $text);
        $this->assertStringContainsString('KvK 12345678', $text);
    }

    private function startCount(): string
    {
        if (! Article::query()->exists()) {
            $this->article();
        }
        $id = $this->postJson('/api/stock-counts', ['kind' => 'tussentijds', 'reference_date' => now('Europe/Amsterdam')->toDateString()])->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    private function lineId(string $count, string $code): string
    {
        $id = StockCountLine::query()->withoutGlobalScopes()->where('count_id', $count)->where('code', $code)->value('id');
        $this->assertIsString($id);

        return $id;
    }
}
