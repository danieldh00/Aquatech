<?php

namespace Tests\Feature\Domains\Mcp;

use App\Domains\Articles\Article;
use App\Domains\Klanten\Customer;
use App\Domains\Settings\Modules;
use App\Domains\Stock\StockLevel;
use App\Domains\Team\Role;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\AiConnector\ConnectorTestHelpers;
use Tests\TestCase;

/**
 * The work order tools of the AI connection (ADR 0065, ADR 0080): concept work order, booking hours and material,
 * the status on number and the recent work orders on the customer card. Same names and input as the old application.
 */
final class WorkOrderToolsTest extends TestCase
{
    use ConnectorTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorOn();
    }

    public function test_concept_work_order_asks_back_then_creates_with_reserved_material(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $this->tokensFor($admin)['access'];
        $article = $this->article('KBI.20.12');

        $this->callTool($token, 'maak_concept_werkorder', ['titel' => 'Winterklaar', 'materiaal' => [['artikelcode' => 'BESTAATNIET', 'aantal' => 1]]])
            ->assertOk()->assertJsonPath('result.structuredContent.status', 'terugvragen');
        $this->assertSame(0, WorkOrder::query()->count());

        $created = $this->callTool($token, 'maak_concept_werkorder', [
            'titel' => 'Winterklaar', 'klant' => ['naam' => 'Fam. de Vries'], 'stappen' => [['titel' => 'Leegblazen', 'uren' => 1.5]],
            'materiaal' => [['artikelcode' => 'kbi.20.12', 'aantal' => 2]],
        ])->assertOk()->assertJsonPath('result.isError', false)->assertJsonPath('result.structuredContent.status', 'open');
        $workOrder = WorkOrder::query()->sole();
        $this->assertSame('Fam. de Vries', $workOrder->customer_name);
        $this->assertNull($workOrder->assignee_id);
        $this->assertStringContainsString('AI-koppeling', $workOrder->internal_note);
        $this->assertSame(2.0, (float) DB::table('stock_reservations')->where('work_order_id', $workOrder->id)->where('article_id', $article->id)->sum('quantity'));
        $this->assertSame($workOrder->number, $created->json('result.structuredContent.nummer'));

        $this->callTool($token, 'status_opvragen', ['soort' => 'werkorder', 'nummer' => strtolower($workOrder->number)])->assertOk()
            ->assertJsonPath('result.structuredContent.status', 'open')->assertJsonPath('result.structuredContent.titel', 'Winterklaar');
    }

    public function test_a_repeated_call_asks_back_instead_of_making_a_second_work_order(): void
    {
        $token = $this->tokensFor(User::factory()->admin()->create())['access'];
        $input = ['titel' => 'Winterklaar', 'klant' => ['naam' => 'Fam. de Vries']];
        $number = $this->callTool($token, 'maak_concept_werkorder', $input)->assertOk()->json('result.structuredContent.nummer');

        $this->callTool($token, 'maak_concept_werkorder', [...$input, 'titel' => 'winterklaar'])->assertOk()
            ->assertJsonPath('result.structuredContent.status', 'terugvragen')->assertJsonPath('result.structuredContent.aangemaakt', false)
            ->assertJsonPath('result.structuredContent.bestaandNummer', $number);
        $this->assertSame(1, WorkOrder::query()->count());

        // Another customer, a confirmed second one, and later on the same again: all made.
        $this->callTool($token, 'maak_concept_werkorder', [...$input, 'klant' => ['naam' => 'Fam. Jansen']])->assertJsonPath('result.structuredContent.status', 'open');
        $this->callTool($token, 'maak_concept_werkorder', [...$input, 'ookAlsHetDubbelLijkt' => true])->assertJsonPath('result.structuredContent.status', 'open');
        $this->travel(11)->minutes();
        $this->callTool($token, 'maak_concept_werkorder', $input)->assertJsonPath('result.structuredContent.status', 'open');
        $this->assertSame(4, WorkOrder::query()->count());
    }

    public function test_book_hours_and_material_in_own_name_with_duplicate_check(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $article = $this->article('KBI.20.12');
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'ontvangst', 'quantity' => '10', 'unit_cost_cents' => 100])->assertCreated();
        $number = $this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated()->json('number');
        $this->assertIsString($number);
        $this->app['auth']->forgetGuards();

        $worker = $this->worker();
        $token = $this->tokensFor($worker)['access'];
        $this->callTool($token, 'boek_uren', ['werkorderNummer' => 'WO-1999-9999', 'uren' => 1])->assertOk()->assertJsonPath('result.isError', true);
        $this->callTool($token, 'boek_uren', ['werkorderNummer' => $number, 'begintijd' => '08:00'])->assertOk()->assertJsonPath('result.isError', true);
        $this->callTool($token, 'boek_uren', ['werkorderNummer' => $number, 'uren' => 1, 'datum' => '2026-13-45'])->assertOk()->assertJsonPath('result.isError', true);
        $this->callTool($token, 'boek_uren', ['werkorderNummer' => $number, 'begintijd' => '8 uur', 'eindtijd' => '12:00'])->assertOk()->assertJsonPath('result.isError', true);
        $this->callTool($token, 'boek_materiaal', ['werkorderNummer' => $number, 'artikelcode' => 'KBI.20.12', 'aantal' => 1, 'datum' => 'morgen'])->assertOk()->assertJsonPath('result.isError', true);
        $this->callTool($token, 'boek_uren', ['werkorderNummer' => $number, 'uren' => 1, 'datum' => 'morgen'])->assertOk()->assertJsonPath('result.isError', true)->assertJsonPath('result.content.0.text', '{"fout":"Geef de datum als JJJJ-MM-DD."}');
        $this->callTool($token, 'boek_uren', ['werkorderNummer' => $number, 'uren' => 2.5, 'datum' => '2026-01-05'])->assertOk()
            ->assertJsonPath('result.structuredContent.geboekt', true)->assertJsonPath('result.structuredContent.uren', 2.5);
        $this->callTool($token, 'boek_uren', ['werkorderNummer' => $number, 'uren' => 2.5, 'datum' => '2026-01-05'])->assertOk()
            ->assertJsonPath('result.structuredContent.status', 'terugvragen');
        $this->callTool($token, 'boek_uren', ['werkorderNummer' => $number, 'uren' => 2.5, 'datum' => '2026-01-05', 'ookAlsHetDubbelLijkt' => true])->assertOk()
            ->assertJsonPath('result.structuredContent.totaalUrenOpWerkorder', 5);
        $this->assertSame(2, DB::table('work_order_hours')->where('user_id', $worker->id)->count());

        $this->callTool($token, 'boek_materiaal', ['werkorderNummer' => $number, 'artikelcode' => 'KBI', 'aantal' => 1])->assertOk()
            ->assertJsonPath('result.structuredContent.status', 'terugvragen');
        $this->callTool($token, 'boek_materiaal', ['werkorderNummer' => $number, 'artikelcode' => 'KBI.20.12', 'aantal' => 3, 'datum' => '2026-01-05'])->assertOk()
            ->assertJsonPath('result.structuredContent.geboekt', true)->assertJsonPath('result.structuredContent.aantal', 3);
        // Reserved for the work order; the stock moves with the final nacalculatie (ADR 0170).
        $this->assertSame(10.0, (float) StockLevel::query()->where('article_id', $article->id)->sole()->on_hand);
        $this->assertSame(3.0, (float) DB::table('stock_reservations')->where('article_id', $article->id)->sum('quantity'));

        // Closed: only with the right planning.
        WorkOrder::query()->where('number', $number)->update(['status' => 'gereed']);
        $this->callTool($token, 'boek_uren', ['werkorderNummer' => $number, 'uren' => 1])->assertOk()->assertJsonPath('result.isError', true);
    }

    public function test_nothing_is_changed_while_the_module_werkorders_is_off(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $number = $this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated()->json('number');
        $this->app['auth']->forgetGuards();
        $token = $this->tokensFor($admin)['access'];
        $this->app->make(Modules::class)->update(['werkorders' => false]);
        $this->app->forgetInstance(Modules::class);

        foreach ([['maak_concept_werkorder', ['titel' => 'Winterklaar']], ['boek_uren', ['werkorderNummer' => $number, 'uren' => 1]]] as [$tool, $arguments]) {
            $this->callTool($token, $tool, $arguments)->assertOk()->assertJsonPath('result.isError', true)
                ->assertJsonPath('result.content.0.text', fn (mixed $text): bool => is_string($text) && str_contains($text, 'module Werkorders'));
        }
        $this->assertSame(1, WorkOrder::query()->count());
        $this->assertSame(0, DB::table('work_order_hours')->count());
    }

    public function test_same_client_id_returns_existing_booking_without_second_audit_line(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $number = $this->postJson('/api/workorders', ['title' => 'Reparatie'])->assertCreated()->json('number');
        $this->assertIsString($number);
        $this->app['auth']->forgetGuards();
        $worker = $this->worker();
        $token = $this->tokensFor($worker)['access'];
        $arguments = ['werkorderNummer' => $number, 'uren' => 1, 'datum' => '2026-01-05'];

        CarbonImmutable::setTestNow('2026-01-05 10:00:00');
        $this->callTool($token, 'boek_uren', $arguments)->assertOk()->assertJsonPath('result.structuredContent.alBestaand', false);
        // Same 10-minute window for the client_id, but outside the duplicate question: the retry lands on the same booking.
        DB::table('work_order_hours')->where('user_id', $worker->id)->update(['created_at' => '2026-01-05 09:58:00']);
        CarbonImmutable::setTestNow('2026-01-05 10:09:59');
        $this->callTool($token, 'boek_uren', $arguments)->assertOk()
            ->assertJsonPath('result.structuredContent.geboekt', true)->assertJsonPath('result.structuredContent.alBestaand', true);
        CarbonImmutable::setTestNow();

        $this->assertSame(1, DB::table('work_order_hours')->where('user_id', $worker->id)->count());
        $this->assertSame(1, DB::table('audit_log')->where('event', 'uren_geboekt')->count());
    }

    public function test_customer_card_lists_recent_work_orders(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $model = new Customer;
        $model->forceFill(['name' => 'Jansen', 'customer_group' => Customer::PRIVATE, 'document_language' => 'nl'])->save();
        $customer = $model->id;
        $this->postJson('/api/workorders', ['title' => 'Onderhoud', 'customer_id' => $customer, 'customer' => ['name' => 'Jansen']])->assertCreated();
        $this->app['auth']->forgetGuards();

        $token = $this->tokensFor($admin)['access'];
        $this->callTool($token, 'klant_details', ['klantId' => $customer])->assertOk()->assertJsonPath('result.structuredContent.recenteWerkorders.0.titel', 'Onderhoud');
    }

    private function article(string $code): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Knie '.$code, 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => 250, 'cost_price_cents' => 100])->save();

        return $article;
    }

    private function worker(): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'uitvoerder-'.Str::lower(Str::random(6)), 'name' => 'Uitvoerder', 'kind' => 'medewerker', 'locked' => false, 'description' => '', 'rights' => ['werkorders.volledig', 'werkorders.uitvoerder']])->save();

        return User::factory()->create(['role_id' => $role->id]);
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
