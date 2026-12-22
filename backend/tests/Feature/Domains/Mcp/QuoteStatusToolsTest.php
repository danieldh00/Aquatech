<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\Articles\Article;
use App\Domains\Klanten\Customer;
use App\Domains\Quotes\Quote;
use App\Domains\Team\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\AiConnector\ConnectorTestHelpers;
use Tests\TestCase;

/**
 * Quotes in the AI connection (TAK-0108): the status of a quote on number, the recent quotes on the customer card (both
 * only for the own quotes without the right `offertes.alle`) and articles without a sale price in the stock list report.
 */
final class QuoteStatusToolsTest extends TestCase
{
    use ConnectorTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorOn();
    }

    public function test_status_and_customer_card_show_the_quote_to_its_owner_and_hide_it_from_a_colleague(): void
    {
        $owner = User::factory()->withRole('installateur')->create();
        $ownerToken = $this->tokensFor($owner)['access'];
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jansen', 'customer_group' => 'particulier', 'address' => 'Dorpsstraat 1, 8071 AB Nunspeet'])->save();
        $article = new Article;
        $article->forceFill(['code' => 'UD.KBI.20.12', 'name' => 'Koppeling', 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => 250])->save();
        $this->callTool($ownerToken, 'maak_concept_offerte', ['klantId' => $customer->id, 'titel' => 'Voortuin', 'regels' => [['artikelcode' => 'UD.KBI.20.12', 'aantal' => 2]]])
            ->assertOk()->assertJsonPath('result.structuredContent.status', 'concept');
        $quote = Quote::query()->sole();

        $this->callTool($ownerToken, 'status_opvragen', ['soort' => 'offerte', 'nummer' => strtolower($quote->number)])->assertOk()
            ->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.status', 'concept')
            ->assertJsonPath('result.structuredContent.nummer', $quote->number)->assertJsonPath('result.structuredContent.totaalInclBtw', $quote->total_cents / 100);
        $this->callTool($ownerToken, 'klant_details', ['klantId' => $customer->id])->assertOk()
            ->assertJsonPath('result.structuredContent.recenteOffertes.0.nummer', $quote->number)->assertJsonPath('result.structuredContent.recenteOffertes.0.titel', 'Voortuin');

        $this->app['auth']->forgetGuards();
        $colleagueToken = $this->tokensFor($this->quoteWriterWithoutAll())['access'];
        $this->callTool($colleagueToken, 'status_opvragen', ['soort' => 'offerte', 'nummer' => $quote->number])->assertOk()->assertJsonPath('result.isError', true);
        $this->callTool($colleagueToken, 'klant_details', ['klantId' => $customer->id])->assertOk()->assertJsonPath('result.structuredContent.recenteOffertes', []);
    }

    public function test_the_stock_list_report_includes_articles_without_a_sale_price(): void
    {
        $token = $this->tokensFor(User::factory()->admin()->create())['access'];
        foreach ([['PRIJS-1', 250], ['EIGEN-ZAND', null]] as [$code, $price]) {
            $article = new Article;
            $article->forceFill(['code' => $code, 'name' => $code, 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => $price])->save();
        }

        $this->callTool($token, 'maak_rapport_excel', ['soort' => 'voorraadlijst'])->assertOk()
            ->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.aantalArtikelen', 2);
    }

    /** A colleague with the right `offertes` and `klanten` but not `offertes.alle`: sees only own quotes. */
    private function quoteWriterWithoutAll(): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'offertes-eigen', 'name' => 'Offertes eigen', 'kind' => 'medewerker', 'locked' => false, 'description' => '', 'rights' => ['offertes.volledig', 'offertes.versturen', 'klanten.volledig']])->save();

        return User::factory()->withRole('offertes-eigen')->create();
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<Response>
     */
    private function callTool(string $token, string $name, array $arguments = []): TestResponse
    {
        return $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => (object) $arguments]], ['Origin' => 'https://claude.ai']);
    }
}
