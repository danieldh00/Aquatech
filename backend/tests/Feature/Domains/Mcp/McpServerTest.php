<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\AiConnector\OAuthGrant;
use App\Domains\Articles\Article;
use App\Domains\Invoices\Invoice;
use App\Domains\Klanten\Customer;
use App\Domains\Mcp\ReportDownloads;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteLine;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\AiConnector\ConnectorTestHelpers;
use Tests\TestCase;

/**
 * The MCP server of the AI connection (ADR 0065): the same JSON-RPC contract and tool names as the old application,
 * so a connected AI app keeps working after the switch-over.
 */
final class McpServerTest extends TestCase
{
    use ConnectorTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorOn();
    }

    public function test_without_a_token_the_answer_is_401_and_only_post_exists(): void
    {
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->assertUnauthorized();
        $this->get('/api/mcp')->assertStatus(405)->assertHeader('Allow', 'POST');
    }

    public function test_foreign_origin_and_unknown_protocol_version_are_refused_before_the_token(): void
    {
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Origin' => 'https://evil.example'])->assertForbidden();
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Mcp-Protocol-Version' => '1999-01-01'])->assertStatus(400);
    }

    public function test_initialize_ping_and_notifications(): void
    {
        $token = $this->tokensFor(User::factory()->withRole('installateur')->create())['access'];

        $this->mcp($token, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']])
            ->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18')->assertJsonPath('result.serverInfo.name', 'aquatech')
            ->assertJsonPath('result.capabilities.tools.listChanged', false);
        $this->mcp($token, 'ping')->assertOk()->assertJsonPath('result', []);
        $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], ['Origin' => 'https://claude.ai'])->assertStatus(202);
        $batch = array_fill(0, 6, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);
        $this->withToken($token)->postJson('/api/mcp', $batch)->assertStatus(400);
    }

    public function test_tools_follow_the_rights_of_the_role(): void
    {
        $installer = $this->toolNames($this->tokensFor(User::factory()->withRole('installateur')->create())['access']);
        $this->assertContains('zoek_klant', $installer);
        $this->assertContains('zoek_artikelen', $installer);
        $this->assertNotContains('openstaande_debiteuren', $installer);

        $admin = $this->toolNames($this->tokensFor(User::factory()->admin()->create())['access']);
        foreach (['zoek_klant', 'maak_klant', 'klant_details', 'zoek_artikelen', 'prijs_voor_klant', 'status_opvragen', 'openstaande_debiteuren', 'maak_rapport_excel', 'maak_concept_offerte'] as $name) {
            $this->assertContains($name, $admin);
        }
    }

    public function test_a_tool_leaves_contact_details_out_without_the_right(): void
    {
        (new Customer)->forceFill(['name' => 'Hoveniersbedrijf Groen', 'email' => 'groen@example.test', 'phone' => '0612345678'])->save();

        $without = $this->tokensFor(User::factory()->withRights('klanten.inzien')->create())['access'];
        $answer = (string) $this->callTool($without, 'zoek_klant', ['zoekterm' => 'groen'])->assertOk()->getContent();
        $this->assertStringContainsString('Hoveniersbedrijf Groen', $answer);
        $this->assertStringNotContainsString('groen@example.test', $answer);
        $this->assertStringNotContainsString('0612345678', $answer);
    }

    public function test_installer_cannot_call_a_tool_outside_the_role(): void
    {
        $token = $this->tokensFor(User::factory()->withRole('installateur')->create())['access'];

        $this->callTool($token, 'openstaande_debiteuren')->assertOk()->assertJsonPath('result.isError', true);
        $this->callTool($token, 'bestaat_niet')->assertOk()->assertJsonPath('error.code', -32602);
    }

    public function test_search_customers_and_articles(): void
    {
        $token = $this->tokensFor(User::factory()->admin()->create())['access'];
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jansen Tuinen', 'customer_group' => 'particulier', 'email' => 'jansen@example.nl'])->save();
        $this->article('UD.KBI.20.12', 'Koppeling 20 mm', 250);

        $this->callTool($token, 'zoek_klant', ['zoekterm' => 'jansen'])->assertOk()->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.klanten.0.id', $customer->id);
        $this->callTool($token, 'zoek_artikelen', ['zoekterm' => 'koppeling'])->assertOk()->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.artikelen.0.code', 'UD.KBI.20.12')
            ->assertJsonPath('result.structuredContent.artikelen.0.prijsExclBtw', 2.5);
    }

    public function test_price_for_customer_uses_the_shop_prices(): void
    {
        $token = $this->tokensFor(User::factory()->admin()->create())['access'];
        $customer = new Customer;
        $customer->forceFill(['name' => 'Particulier', 'customer_group' => 'particulier'])->save();
        $article = $this->article('KBI.25.34', 'Knie 25 mm', 1000);
        $this->article('KBI.32.1', 'Knie 32 mm', 1500);
        $terms = new ShopArticleTerms;
        $terms->forceFill(['article_id' => $article->id, 'published' => true])->save();

        $response = $this->callTool($token, 'prijs_voor_klant', ['klantId' => $customer->id, 'artikelen' => [['artikelcode' => 'KBI.25.34', 'aantal' => 2], ['artikelcode' => 'KBI.32.1']]])
            ->assertOk()->assertJsonPath('result.isError', false);
        $response->assertJsonPath('result.structuredContent.artikelen.0.artikelcode', 'KBI.25.34')
            ->assertJsonPath('result.structuredContent.artikelen.0.offerteprijsExclBtw', 10)
            ->assertJsonPath('result.structuredContent.artikelen.0.webshop.prijsExclBtw', 10)
            ->assertJsonPath('result.structuredContent.artikelen.0.webshop.prijsInclBtw', 12.1)
            // Not in the webshop: only the quote price.
            ->assertJsonPath('result.structuredContent.artikelen.1.webshop', null);
    }

    public function test_the_same_article_in_two_quantities_gets_the_price_of_each_quantity(): void
    {
        $token = $this->tokensFor(User::factory()->admin()->create())['access'];
        $customer = new Customer;
        $customer->forceFill(['name' => 'Hovenier', 'customer_group' => 'zakelijk', 'wholesale' => true])->save();
        $article = $this->article('KBI.25.34', 'Knie 25 mm', 1000);
        (new ShopArticleTerms)->forceFill(['article_id' => $article->id, 'published' => true, 'price_tiers' => [['min_qty' => 100, 'discount_bp' => 1000]]])->save();

        $prices = $this->callTool($token, 'prijs_voor_klant', ['klantId' => $customer->id, 'artikelen' => [['artikelcode' => 'KBI.25.34', 'aantal' => 1], ['artikelcode' => 'KBI.25.34', 'aantal' => 100]]])
            ->assertOk()->assertJsonPath('result.isError', false);
        $prices->assertJsonPath('result.structuredContent.artikelen.0.webshop.prijsExclBtw', 10)
            ->assertJsonPath('result.structuredContent.artikelen.1.webshop.prijsExclBtw', 9);
    }

    public function test_the_customer_card_follows_the_scopes_of_the_connection(): void
    {
        $token = $this->tokensFor(User::factory()->admin()->create())['access'];
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jansen', 'customer_group' => 'particulier'])->save();
        $this->callTool($token, 'klant_details', ['klantId' => $customer->id])->assertOk()
            ->assertJsonStructure(['result' => ['structuredContent' => ['openstaand', 'recenteOffertes', 'recenteWerkorders']]]);

        OAuthGrant::query()->sole()->forceFill(['scopes' => ['klanten.lezen']])->save();
        $this->callTool($token, 'klant_details', ['klantId' => $customer->id])->assertOk()->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.naam', 'Jansen')
            ->assertJsonMissingPath('result.structuredContent.openstaand')->assertJsonMissingPath('result.structuredContent.recenteOffertes')->assertJsonMissingPath('result.structuredContent.recenteWerkorders');
    }

    public function test_open_debtors_and_the_excel_report_for_the_same_user_only(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $this->tokensFor($admin)['access'];
        $invoice = new Invoice;
        $invoice->forceFill([
            'number' => 'F2026-0001', 'status' => Invoice::FINAL, 'kind' => Invoice::INVOICE, 'source' => 'handmatig', 'customer' => ['name' => 'Jansen'], 'customer_name' => 'Jansen', 'vat_breakdown' => [],
            'invoice_date' => '2026-11-01', 'due_date' => '2026-11-15', 'total_cents' => 12100,
        ])->save();

        $this->callTool($token, 'openstaande_debiteuren')->assertOk()->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.totaalOpenstaand', 121)
            ->assertJsonPath('result.structuredContent.debiteuren.0.facturen.0.nummer', 'F2026-0001');

        // Credited in full: no longer overdue, for the assistant too.
        $invoice->forceFill(['credited_at' => now()])->save();
        $this->callTool($token, 'openstaande_debiteuren')->assertOk()->assertJsonPath('result.structuredContent.totaalTeLaat', 0);
        $invoice->forceFill(['credited_at' => null])->save();
        $report = $this->callTool($token, 'maak_rapport_excel', ['soort' => 'openstaande_facturen'])->assertOk()->assertJsonPath('result.isError', false);
        $link = $report->json('result.structuredContent.downloadLink');
        $this->assertIsString($link);
        $path = (string) parse_url($link, PHP_URL_PATH);
        $this->assertStringStartsWith('/app/ai-rapport/', $path);
        // The SPA page fetches the file from the API with the session of the user.
        $api = '/api/mcp-download/'.substr($path, strlen('/app/ai-rapport/'));

        $this->app['auth']->forgetGuards();
        $this->getJson($api)->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->create())->getJson($api)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $download = $this->actingAs($admin)->get($api)->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', (string) $download->getContent());
        $this->assertStringContainsString('openstaande-facturen-', (string) $download->headers->get('Content-Disposition'));

        $this->callTool($token, 'maak_rapport_excel', ['soort' => 'urenstaat', 'van' => '2026-01-01', 'tot' => '2026-01-31'])->assertOk()
            ->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.soort', 'urenstaat');
        $this->callTool($token, 'maak_rapport_excel', ['soort' => 'urenstaat', 'van' => '1 januari', 'tot' => '2026-13-45'])->assertOk()->assertJsonPath('result.isError', true)
            ->assertJsonPath('result.content.0.text', fn (mixed $text): bool => is_string($text) && str_contains($text, 'JJJJ-MM-DD'));
        $this->callTool($token, 'maak_rapport_excel', ['soort' => 'urenstaat', 'van' => '2024-01-01', 'tot' => '2026-01-31'])->assertOk()->assertJsonPath('result.isError', true);
    }

    public function test_concept_quote_asks_back_when_unclear_and_makes_a_concept_with_prices_from_aquatech(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $this->tokensFor($admin)['access'];
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jansen', 'customer_group' => 'particulier', 'address' => 'Dorpsstraat 1, 8071 AB Nunspeet'])->save();
        $this->article('UD.KBI.20.12', 'Koppeling 20 mm', 250);

        // Unknown code and no customer: nothing made, questions back.
        $this->callTool($token, 'maak_concept_offerte', ['regels' => [['artikelcode' => 'BESTAAT.NIET', 'aantal' => 2]]])->assertOk()
            ->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.status', 'terugvragen')
            ->assertJsonPath('result.structuredContent.aangemaakt', false);
        $this->assertSame(0, Quote::query()->count());

        $response = $this->callTool($token, 'maak_concept_offerte', [
            'klantId' => $customer->id, 'titel' => 'Beregening voortuin',
            'regels' => [
                ['artikelcode' => 'ud.kbi.20.12', 'aantal' => 4, 'prijsExclBtw' => 99],
                ['omschrijving' => 'Sleuf graven', 'aantal' => 3.5, 'soort' => 'arbeid', 'twijfel' => true, 'notitie' => 'Lengte geschat'],
            ],
            'ookMetOpenPunten' => true,
        ])->assertOk()->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.status', 'concept');
        $id = $response->json('result.structuredContent.offerteId');
        $this->assertIsString($id);
        $quote = Quote::query()->findOrFail($id);
        $this->assertSame(Quote::DRAFT, $quote->status);
        $this->assertSame($customer->id, $quote->customer_id);
        $this->assertSame($admin->id, $quote->owner_id);
        $lines = QuoteLine::query()->where('quote_id', $id)->orderBy('position')->get();
        // The article price comes from AquaTech (2.50), not from the AI (99); the labour line gets the hourly rate.
        $this->assertSame(250, $lines[0]->unit_price_cents);
        $this->assertStringContainsString('wijkt af', (string) $lines[0]->note);
        $this->assertSame(350, $lines[1]->quantity_hundredths);
        $this->assertSame('arbeid', $lines[1]->section);
        $this->assertSame(5500, $lines[1]->unit_price_cents);
        $this->assertStringContainsString('Lengte geschat', (string) $lines[1]->note);
        $response->assertJsonPath('result.structuredContent.link', fn (mixed $link): bool => is_string($link) && str_ends_with($link, '/app/offertes/'.$id));
    }

    public function test_a_repeated_call_asks_back_instead_of_making_a_second_quote(): void
    {
        $token = $this->tokensFor(User::factory()->admin()->create())['access'];
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jansen', 'customer_group' => 'particulier'])->save();
        $input = ['klantId' => $customer->id, 'regels' => [['omschrijving' => 'Sleuf graven', 'aantal' => 3, 'soort' => 'arbeid']]];
        $number = $this->callTool($token, 'maak_concept_offerte', $input)->assertOk()->json('result.structuredContent.nummer');

        $this->callTool($token, 'maak_concept_offerte', $input)->assertOk()->assertJsonPath('result.structuredContent.status', 'terugvragen')
            ->assertJsonPath('result.structuredContent.bestaandNummer', $number);
        $this->assertSame(1, Quote::query()->count());

        $this->callTool($token, 'maak_concept_offerte', [...$input, 'ookAlsHetDubbelLijkt' => true])->assertJsonPath('result.structuredContent.status', 'concept');
        $this->callTool($token, 'maak_concept_offerte', [...$input, 'titel' => 'Achtertuin'])->assertJsonPath('result.structuredContent.status', 'concept');
        $this->assertSame(3, Quote::query()->count());
    }

    public function test_a_waiting_report_is_gone_once_the_rights_of_its_user_changed(): void
    {
        $user = User::factory()->withRights('voorraad.inzien', 'gegevens.artikelprijzen')->create();
        $stored = app(ReportDownloads::class)->put($user, 'voorraadlijst', 'inhoud');
        $this->assertNotNull($stored);

        $this->actingAs($user)->get('/api/mcp-download/'.$stored['token'])->assertOk();
        $user->forceFill(['right_changes' => ['added' => [], 'removed' => ['gegevens.artikelprijzen']]])->save();
        $this->actingAs($user->refresh())->getJson('/api/mcp-download/'.$stored['token'])->assertNotFound();
    }

    public function test_catalogue_for_beheer_lists_the_tools(): void
    {
        $this->getJson('/api/admin/ai-connector/tools')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create())->getJson('/api/admin/ai-connector/tools')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $tools = $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/ai-connector/tools')->assertOk()->json('tools');
        $this->assertIsArray($tools);
        $available = array_column($tools, 'available', 'name');
        $this->assertTrue($available['zoek_klant']);
        $this->assertTrue($available['plan_maken']);
        $this->assertTrue($available['boek_uren']);
        $this->assertTrue($available['plan_omzetten']);
    }

    private function article(string $code, string $name, int $priceCents): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => $name, 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => $priceCents])->save();

        return $article;
    }

    /**
     * @return list<string>
     */
    private function toolNames(string $token): array
    {
        $tools = $this->mcp($token, 'tools/list')->assertOk()->json('result.tools');
        $this->assertIsArray($tools);

        return array_values(array_map(static fn (mixed $tool): string => is_array($tool) && is_string($tool['name'] ?? null) ? $tool['name'] : '', $tools));
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<Response>
     */
    private function callTool(string $token, string $name, array $arguments = []): TestResponse
    {
        return $this->mcp($token, 'tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return TestResponse<Response>
     */
    private function mcp(string $token, string $method, array $params = []): TestResponse
    {
        return $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], ['Origin' => 'https://claude.ai']);
    }
}
