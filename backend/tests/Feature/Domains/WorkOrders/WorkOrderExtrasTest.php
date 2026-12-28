<?php

namespace Tests\Feature\Domains\WorkOrders;

use App\Domains\Articles\Article;
use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Stock\StockLevel;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Meerwerk (Melding: TAK-0354, ADR 0170): the installer adds and sends, the administrator decides, and an approved line is on
 * exactly one invoice.
 */
final class WorkOrderExtrasTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private Article $article;

    private User $admin;

    private User $installer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->admin()->create();
        $this->installer = User::factory()->withRights('werkorders.volledig', 'gegevens.artikelprijzen')->create();
        $this->actingAs($this->admin);
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'verkooporder-automatisch' => false]])->assertOk();
        app(Settings::class)->set('quoting', ['hourly_rate_cents' => 6000, 'hourly_cost_cents' => 3000]);
        $this->article = $this->shopArticle('KOP-25', 400);
        $this->postJson("/api/stock/articles/{$this->article->id}/movements", ['kind' => 'ontvangst', 'quantity' => '10', 'unit_cost_cents' => 100])->assertCreated();
    }

    public function test_the_installer_adds_and_sends_without_seeing_a_rate(): void
    {
        $id = $this->workOrder();
        $this->actingAs($this->installer);
        $this->getJson($this->url($id).'/articles?q=KOP')->assertOk()->assertJsonPath('data.0.id', $this->article->id)->assertJsonPath('data.0.article_price_cents', 400)->assertJsonPath('data.0.free', '10');

        $input = ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 300, 'client_id' => 'k1', 'unit_price_cents' => 1];
        $this->postJson($this->url($id), $input)->assertCreated()
            ->assertJsonPath('data.0.article_price_cents', 400)->assertJsonPath('data.0.article_amount_cents', 1200)->assertJsonPath('article_amount_cents', 1200)
            ->assertJsonPath('can_decide', false)->assertJsonPath('data.0.editable', true)->assertJsonMissingPath('totals');
        // The same line again (no network, retry) is stored once.
        $this->postJson($this->url($id), $input)->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(3.0, $this->reserved($id));

        $this->postJson($this->url($id), ['kind' => 'uren', 'quantity_hundredths' => 150])->assertUnprocessable()->assertJsonPath('code', 'extra_text');
        $added = $this->postJson($this->url($id), ['kind' => 'uren', 'quantity_hundredths' => 150, 'description' => 'Boomwortels weggehaald'])->assertCreated();
        $hours = $this->lineOf($added, 'uren');
        // No rate or amount for the hours, not even hidden in the answer.
        $this->assertSame([], array_filter(array_keys($hours), static fn (int|string $key): bool => str_ends_with((string) $key, '_cents')));
        $this->assertStringNotContainsString('6000', (string) $added->getContent());

        $article = $this->lineOf($added, 'artikel');
        $this->putJson($this->url($id).'/'.$article['id'], ['quantity_hundredths' => 200])->assertOk()->assertJsonPath('article_amount_cents', 800);
        $this->assertSame(2.0, $this->reserved($id));

        $this->postJson($this->url($id).'/submit')->assertOk()->assertJsonPath('data.0.status', 'verstuurd')->assertJsonPath('data.0.status_label', 'Wacht op goedkeuring')->assertJsonPath('data.0.editable', false);
        $this->putJson($this->url($id).'/'.$article['id'], ['quantity_hundredths' => 900])->assertConflict()->assertJsonPath('code', 'extra_sent');
        $this->deleteJson($this->url($id).'/'.$article['id'])->assertConflict();
        $this->postJson($this->url($id).'/submit')->assertConflict()->assertJsonPath('code', 'nothing_to_send');
        $this->postJson($this->url($id).'/decide', ['decision' => 'goedkeuren', 'lines' => [['id' => $article['id']]]])->assertForbidden();
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public function test_approved_lines_are_on_the_invoice_once_under_a_heading(): void
    {
        $id = $this->workOrder(['materials' => [], 'steps' => [['title' => 'Aanleg', 'hours' => 1]]]);
        $this->actingAs($this->installer);
        $this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 300])->assertCreated();
        $lines = $this->postJson($this->url($id), ['kind' => 'uren', 'quantity_hundredths' => 100, 'description' => 'Extra sleuf'])->assertCreated();
        $this->postJson($this->url($id).'/submit')->assertOk();

        $this->actingAs($this->admin);
        // Gereed with an open decision: the invoice waits.
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(0, DB::table('invoices')->count());
        $this->postJson('/api/workorders/'.$id.'/costing/finalize', ['revision' => 0])->assertConflict()->assertJsonPath('code', 'extra_open');

        $article = $this->lineOf($lines, 'artikel')['id'];
        $hours = $this->lineOf($lines, 'uren')['id'];
        // Saving a price is no decision.
        $this->decide($id, 'opslaan', [['id' => $hours, 'unit_price_cents' => 5000]])->assertOk()->assertJsonPath('totals.hours_cents', 5000)->assertJsonPath('data.1.status', 'verstuurd');
        $this->assertSame(0, DB::table('invoices')->count());
        $this->decide($id, 'goedkeuren', [['id' => $article, 'quantity_hundredths' => 200, 'unit_price_cents' => 350], ['id' => $hours]])->assertOk()
            ->assertJsonPath('totals.approved_cents', 700 + 5000)->assertJsonPath('data.0.invoiced', true);

        $invoice = DB::table('invoices')->sole();
        $this->assertSame(6000 + 700 + 5000, $invoice->excl_cents);
        $this->assertSame(['Arbeid', 'Meerwerk', $this->article->name, 'Extra sleuf'], DB::table('invoice_lines')->orderBy('position')->pluck('description')->all());

        // Nothing makes it billed a second time, and a billed line is closed.
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'already_invoiced');
        $this->decide($id, 'goedkeuren', [['id' => $article]])->assertConflict()->assertJsonPath('code', 'extra_invoiced');
        $this->deleteJson($this->url($id).'/'.$article)->assertConflict();
        $this->assertSame(1, DB::table('invoices')->count());
        $this->assertIsString($invoice->id);
        $this->get('/api/invoices/'.$invoice->id.'/pdf')->assertOk();

        // The nacalculatie takes the Meerwerk over: cost 2 x 1,00 and 2 h x 30,00.
        $this->postJson('/api/workorders/'.$id.'/costing/finalize', ['revision' => 0])->assertOk()->assertJsonPath('cost.materials_cents', 200)->assertJsonPath('cost.labour_cents', 6000);
        $this->assertSame(8.0, (float) StockLevel::query()->where('article_id', $this->article->id)->sole()->on_hand);
        $this->postJson($this->url($id), ['kind' => 'uren', 'quantity_hundredths' => 100, 'description' => 'Later'])->assertConflict()->assertJsonPath('code', 'costing_final');
    }

    public function test_meerwerk_after_the_invoice_gets_its_own_invoice_once(): void
    {
        $id = $this->workOrder(['steps' => [['title' => 'Aanleg', 'hours' => 1]]]);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(1, DB::table('invoices')->count());

        // The administrator's own line is approved at once, and waits for the button with its quantity and price open.
        $added = $this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 100])->assertCreated()
            ->assertJsonPath('data.0.status', 'goedgekeurd')->assertJsonPath('data.0.invoiced', false);
        $this->decide($id, 'goedkeuren', [['id' => $this->lineOf($added, 'artikel')['id']]])->assertOk()->assertJsonPath('data.0.invoiced', true);
        $second = DB::table('invoices')->where('work_order_id', $id)->where('source', 'meerwerk')->value('id');
        $this->assertIsString($second);
        $this->assertSame('meerwerk', DB::table('invoices')->where('id', $second)->value('source'));
        $this->assertSame(400, DB::table('invoices')->where('id', $second)->value('excl_cents'));
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertConflict();

        // Deleting the draft frees the line; the next invoice has it, once.
        $this->deleteJson('/api/invoices/'.$second)->assertNoContent();
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertConflict();
        $this->assertSame(6400, (int) DB::table('invoices')->sum('excl_cents'));
    }

    public function test_an_article_added_after_the_invoice_is_billed_with_the_quantity_and_price_filled_in_afterwards(): void
    {
        $id = $this->workOrder(['steps' => [['title' => 'Aanleg', 'hours' => 1]]]);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();

        // What the screen does: add one, fill in the numbers, then "Goedkeuren, op de factuur" (Melding: TAK-0422).
        $added = $this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 100])->assertCreated();
        $line = $this->lineOf($added, 'artikel')['id'];
        $this->decide($id, 'opslaan', [['id' => $line, 'quantity_hundredths' => 1000, 'unit_price_cents' => 350]])->assertOk()->assertJsonPath('data.0.invoiced', false);
        $this->assertSame(0, DB::table('invoices')->where('source', 'meerwerk')->count());
        $this->decide($id, 'goedkeuren', [['id' => $line]])->assertOk()->assertJsonPath('data.0.invoiced', true);

        $draft = DB::table('invoices')->where('source', 'meerwerk')->sole();
        $this->assertSame(3500, $draft->excl_cents);
        $this->assertSame(1000, DB::table('invoice_lines')->where('invoice_id', $draft->id)->where('code', 'KOP-25')->value('quantity_hundredths'));
    }

    public function test_lines_approved_one_after_the_other_come_on_one_draft_and_keep_what_the_office_changed(): void
    {
        $id = $this->workOrder(['steps' => [['title' => 'Aanleg', 'hours' => 1]]]);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->addAndApprove($id, 100);
        DB::table('invoices')->where('source', 'meerwerk')->update(['notes' => 'Zoals besproken']);
        $this->addAndApprove($id, 200);

        $draft = DB::table('invoices')->where('source', 'meerwerk')->sole();
        $this->assertSame([1200, 'Zoals besproken'], [$draft->excl_cents, $draft->notes]);
        $this->assertSame(['Meerwerk', 'KOP-25', 'KOP-25'], DB::table('invoice_lines')->where('invoice_id', $draft->id)->orderBy('position')->selectRaw('coalesce(code, description) as label')->pluck('label')->all());

        // A final invoice never changes: the next line starts a new draft.
        DB::table('invoices')->where('id', $draft->id)->update(['status' => 'definitief', 'number' => 'F-1']);
        $this->addAndApprove($id, 100);
        $this->assertSame([400, 1200], DB::table('invoices')->where('source', 'meerwerk')->orderBy('excl_cents')->pluck('excl_cents')->all());

        // A discount the office gave on the draft is not taken from what comes later.
        DB::table('invoices')->where('source', 'meerwerk')->where('status', 'concept')->update(['discount_bp' => 1000]);
        $this->addAndApprove($id, 100);
        $this->assertSame(3, DB::table('invoices')->where('source', 'meerwerk')->count());
    }

    public function test_a_decision_after_the_invoice_bills_only_its_own_lines(): void
    {
        $id = $this->workOrder(['steps' => [['title' => 'Aanleg', 'hours' => 1]]]);
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->actingAs($this->installer);
        $article = ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 100];
        $first = $this->postJson($this->url($id), $article)->assertCreated()->json('data.0.id');
        $second = $this->postJson($this->url($id), $article)->assertCreated()->json('data.1.id');
        $this->postJson($this->url($id).'/submit')->assertOk();
        $this->actingAs($this->admin);
        $own = $this->postJson($this->url($id), $article)->assertCreated()->assertJsonPath('data.2.to_bill', true)->json('data.2.id');

        $this->decide($id, 'niet_doorberekenen', [['id' => $first]])->assertOk();
        $this->assertSame(0, DB::table('invoices')->where('source', 'meerwerk')->count());
        $this->decide($id, 'goedkeuren', [['id' => $second]])->assertOk()
            ->assertJsonPath('data.1.invoiced', true)->assertJsonPath('data.2.invoiced', false)->assertJsonPath('data.2.to_bill', true);
        $this->decide($id, 'opslaan', [['id' => $own, 'quantity_hundredths' => 500]])->assertOk();
        $this->decide($id, 'goedkeuren', [['id' => $own]])->assertOk()->assertJsonPath('data.2.invoiced', true)->assertJsonPath('data.2.to_bill', false);
        $this->assertSame(2400, DB::table('invoices')->where('source', 'meerwerk')->sole()->excl_cents);
    }

    /** Adds an article as the administrator and presses "Goedkeuren, op de factuur" for it. */
    private function addAndApprove(string $id, int $quantity): void
    {
        $this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => $quantity])->assertCreated();
        $line = DB::table('work_order_extras')->where('work_order_id', $id)->whereNull('invoice_id')->value('id');
        $this->assertIsString($line);
        $this->decide($id, 'goedkeuren', [['id' => $line]])->assertOk();
    }

    public function test_meerwerk_after_an_invoice_made_on_the_quote_is_billed_once(): void
    {
        $quote = $this->postJson('/api/quotes', ['title' => 'Aanleg', 'customer' => ['name' => 'Jan Tuin'], 'lines' => [
            ['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
        ]])->assertCreated()->json('id');
        $this->assertIsString($quote);
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/invoice', [])->assertSuccessful();
        // Also before Gereed the line says that it waits: the invoice on the quote counts.
        $added = $this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 200])->assertCreated()->assertJsonPath('data.0.to_bill', true);
        $this->decide($id, 'goedkeuren', [['id' => $this->lineOf($added, 'artikel')['id']]])->assertOk()->assertJsonPath('data.0.invoiced', true);
        $this->assertSame([5500, 800], DB::table('invoices')->orderBy('created_at')->orderByDesc('excl_cents')->pluck('excl_cents')->map(static fn (mixed $cents): int => is_numeric($cents) ? (int) $cents : 0)->all());
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'already_invoiced');
        // Both invoices together are the revenue of the work order.
        DB::table('invoices')->update(['status' => 'definitief', 'number' => DB::raw("'F-' || excl_cents")]);
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('revenue_cents', 6300);
        // A credited invoice frees the line again, on the screen too.
        DB::table('invoices')->where('source', 'meerwerk')->update(['credited_at' => now()]);
        $this->getJson($this->url($id))->assertOk()->assertJsonPath('data.0.invoiced', false);
    }

    public function test_the_discount_of_the_quote_does_not_apply_to_meerwerk(): void
    {
        $quote = $this->idOf($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin'], 'discount_type' => 'pct', 'discount_bp' => 1000,
            'lines' => [['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 10000, 'vat_rate' => 21, 'section' => 'arbeid']],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 200])->assertCreated();
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $this->assertSame(9000 + 800, DB::table('invoices')->value('excl_cents'));
    }

    public function test_the_discount_of_the_quote_stays_on_its_own_vat_rate(): void
    {
        foreach ([['discount_type' => 'pct', 'discount_bp' => 1000], ['discount_type' => 'amount', 'discount_cents' => 10000]] as $discount) {
            $quote = $this->idOf($this->postJson('/api/quotes', [
                'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin'], ...$discount,
                'lines' => [['description' => 'Aanleg', 'quantity' => '1', 'unit' => 'uur', 'unit_price_cents' => 100000, 'vat_rate' => 21, 'section' => 'arbeid']],
            ])->assertCreated());
            $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
            $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
            $extra = $this->lineOf($this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 100])->assertCreated(), 'artikel')['id'];
            DB::table('work_order_extras')->where('id', $extra)->update(['status' => 'goedgekeurd', 'unit_price_cents' => 100000, 'vat_rate' => 9]);
            $invoice = $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated()->json('invoice_id');
            // 900,00 at 21% and 1.000,00 at 9%.
            $row = DB::table('invoices')->where('id', $invoice)->sole();
            $this->assertSame([190000, 18900 + 9000], [$row->excl_cents, $row->vat_cents]);
            $this->assertSame(-10000, DB::table('invoice_lines')->where('invoice_id', $invoice)->where('description', 'like', 'Korting%')->value('unit_price_cents'));
        }
    }

    /** Melding: TAK-0435. */
    public function test_with_reverse_charge_each_discount_line_says_which_lines_it_is_on(): void
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Tuin GmbH', 'vat_number' => 'DE123456789', 'vat_status' => 'geldig'])->save();
        $line = ['quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 10000, 'section' => 'materiaal'];
        $quote = $this->idOf($this->postJson('/api/quotes', [
            'title' => 'Beregening', 'customer_id' => $customer->id, 'customer' => ['name' => 'Tuin GmbH'], 'vat_reverse_charge' => true, 'discount_type' => 'pct', 'discount_bp' => 1000,
            'lines' => [[...$line, 'description' => 'Pomp', 'vat_rate' => 21], [...$line, 'description' => 'Plant', 'vat_rate' => 9]],
        ])->assertCreated());
        $this->postJson('/api/quotes/'.$quote.'/status', ['status' => 'akkoord'])->assertOk();
        $id = $this->idOf($this->postJson('/api/workorders', ['quote_id' => $quote])->assertCreated());
        $this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 200])->assertCreated();
        $invoice = $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated()->json('invoice_id');

        $row = DB::table('invoices')->where('id', $invoice)->sole();
        $this->assertSame([18000 + 800, 0], [$row->excl_cents, $row->vat_cents]);
        $this->assertEqualsCanonicalizing(['Korting 10%, artikelen met normaal 21% btw', 'Korting 10%, artikelen met normaal 9% btw'],
            DB::table('invoice_lines')->where('invoice_id', $invoice)->where('description', 'like', 'Korting%')->pluck('description')->all());
    }

    public function test_sending_back_and_not_charging(): void
    {
        $id = $this->workOrder();
        $this->actingAs($this->installer);
        $hours = $this->lineOf($this->postJson($this->url($id), ['kind' => 'uren', 'quantity_hundredths' => 100, 'description' => 'Extra sleuf'])->assertCreated(), 'uren')['id'];
        $this->postJson($this->url($id).'/submit')->assertOk();
        $this->actingAs($this->admin);
        $this->decide($id, 'goedkeuren', [['id' => $hours, 'unit_price_cents' => 7000]])->assertOk();
        $this->decide($id, 'terug', [['id' => $hours]])->assertOk()->assertJsonPath('data.0.status', 'concept');
        $this->assertNull(DB::table('work_order_extras')->value('unit_price_cents'));
        $this->decide($id, 'niet_doorberekenen', [['id' => $hours]])->assertOk()->assertJsonPath('data.0.status', 'niet_doorberekend');
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertSame(0, DB::table('invoices')->count());
        // Not charged, but it did cost an hour.
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('cost.labour_cents', 3000)->assertJsonPath('revenue_cents', 0);
    }

    public function test_extra_hours_are_part_of_the_booked_day(): void
    {
        $id = $this->workOrder();
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 600])->assertCreated();
        $line = $this->lineOf($this->postJson($this->url($id), ['kind' => 'uren', 'quantity_hundredths' => 200, 'description' => 'Extra sleuf'])->assertCreated(), 'uren')['id'];
        $this->decide($id, 'goedkeuren', [['id' => $line, 'unit_price_cents' => 6000]])->assertOk();

        // 10 hours at 30, not 12; the invoice will be 10 hours at 60.
        $costing = $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('cost.labour_cents', 30000)->assertJsonPath('revenue_cents', 60000);
        $this->assertSame(['uren' => 800, 'x:'.$line => 200], array_column($this->rows($costing->json('lines')), 'actual_hundredths', 'key'));
        $this->putJson('/api/workorders/'.$id, ['status' => 'gereed'])->assertOk();
        $this->assertEqualsCanonicalizing([['Arbeid (geboekte uren)', 800], ['Meerwerk', 0], ['Extra sleuf', 200]],
            DB::table('invoice_lines')->get()->map(static fn (object $row): array => [$row->description, $row->quantity_hundredths])->all());

        // Somebody's own hours are all the hours of his day.
        $this->putJson('/api/workorders-results/owner', ['user_id' => $this->admin->id])->assertOk();
        $this->getJson('/api/workorders-results')->assertOk()->assertJsonPath('totals.own_hours_hundredths', 1000);
    }

    public function test_a_day_with_only_extra_hours_is_not_billed_as_the_planned_hours(): void
    {
        $id = $this->workOrder(['steps' => [['title' => 'Repareren', 'hours' => 5]]]);
        $this->postJson('/api/workorders/'.$id.'/hours', ['work_date' => '2026-01-05', 'minutes' => 120])->assertCreated();
        $this->postJson($this->url($id), ['kind' => 'uren', 'quantity_hundredths' => 200, 'description' => 'Extra sleuf'])->assertCreated();
        $this->getJson('/api/workorders/'.$id.'/costing')->assertOk()->assertJsonPath('cost.labour_cents', 6000);
        $this->postJson('/api/workorders/'.$id.'/invoice')->assertCreated();
        $this->assertSame(0, DB::table('invoice_lines')->where('description', 'like', 'Arbeid%')->count());
    }

    public function test_rights_organisation_and_input(): void
    {
        $id = $this->workOrder();
        $line = $this->lineOf($this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => $this->article->id, 'quantity_hundredths' => 100])->assertCreated(), 'artikel')['id'];
        $this->postJson($this->url($id), ['kind' => 'kapot', 'quantity_hundredths' => 0])->assertUnprocessable()->assertJsonValidationErrors(['kind', 'quantity_hundredths']);
        $this->postJson($this->url($id), ['kind' => 'artikel', 'quantity_hundredths' => 100])->assertUnprocessable()->assertJsonValidationErrors('article_id');
        $this->postJson($this->url($id), ['kind' => 'artikel', 'article_id' => (string) Str::uuid(), 'quantity_hundredths' => 100])->assertUnprocessable()->assertJsonPath('code', 'extra_article');
        $this->decide($id, 'kapot', [['id' => $line]])->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->decide($id, 'goedkeuren', [['id' => (string) Str::uuid()]])->assertNotFound();
        $this->getJson($this->url($id).'/articles?q=a')->assertUnprocessable();

        $other = $this->workOrder();
        $this->putJson($this->url($other).'/'.$line, ['quantity_hundredths' => 100])->assertNotFound();
        $this->deleteJson($this->url($other).'/'.$line)->assertNotFound();

        $this->actingAs(User::factory()->withRights('werkorders.inzien')->create());
        $this->getJson($this->url($id))->assertOk()->assertJsonPath('can_edit', false);
        $this->postJson($this->url($id), ['kind' => 'uren', 'quantity_hundredths' => 100, 'description' => 'X'])->assertForbidden();
        $this->actingAs(User::factory()->withRights('artikelen.inzien')->create());
        $this->getJson($this->url($id))->assertForbidden();

        $this->actingAs($this->admin);
        DB::table('work_orders')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson($this->url($id))->assertNotFound();
        $this->getJson($this->url($id).'/articles?q=KOP')->assertNotFound();
        $this->postJson($this->url($id), ['kind' => 'uren', 'quantity_hundredths' => 100, 'description' => 'X'])->assertNotFound();
        $this->postJson($this->url($id).'/submit')->assertNotFound();
        $this->decide($id, 'goedkeuren', [['id' => $line]])->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->getJson($this->url($id))->assertUnauthorized();
        $this->postJson($this->url($id).'/submit')->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function workOrder(array $data = []): string
    {
        return $this->idOf($this->postJson('/api/workorders', ['title' => 'Reparatie', 'data' => $data])->assertCreated());
    }

    private function url(string $id): string
    {
        return '/api/workorders/'.$id.'/extras';
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return TestResponse<Response>
     */
    private function decide(string $id, string $decision, array $lines): TestResponse
    {
        return $this->postJson($this->url($id).'/decide', ['decision' => $decision, 'lines' => $lines]);
    }

    private function reserved(string $id): float
    {
        return (float) DB::table('stock_reservations')->where('work_order_id', $id)->sum('quantity');
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function rows(mixed $value): array
    {
        $this->assertIsArray($value);

        return array_values(array_filter($value, is_array(...)));
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array{id: string}&array<array-key, mixed>
     */
    private function lineOf(TestResponse $response, string $kind): array
    {
        $lines = $response->json('data');
        $this->assertIsArray($lines);
        foreach ($lines as $line) {
            if (is_array($line) && ($line['kind'] ?? null) === $kind && is_string($line['id'] ?? null)) {
                return $line;
            }
        }
        $this->fail('Geen regel van soort '.$kind);
    }

    /**
     * @param  TestResponse<covariant Response>  $response
     */
    private function idOf(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
