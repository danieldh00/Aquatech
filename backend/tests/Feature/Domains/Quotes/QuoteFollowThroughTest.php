<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Quotes\FollowUp\QuoteFollowUps;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteDecisionMail;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\ConfiguresMail;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * Following up quotes (Melding: TAK-0541): accepted quotes nothing was done with, expired quotes and a longer validity,
 * today's prices, the reminder of one quote, deleted quotes and the customer who asks for a new one.
 */
final class QuoteFollowThroughTest extends TestCase
{
    use ConfiguresMail, FakesPdok, RefreshDatabase, StockTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        $this->configureMail();
        CarbonImmutable::setTestNow('2026-06-15 10:00:00');
        Mail::fake();
    }

    public function test_an_accepted_quote_nothing_was_done_with_is_a_task_and_a_filter_until_something_is_made(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $newest = $this->quote('Nieuwste', ['status' => 'akkoord', 'responded_at' => '2026-06-14 09:00:00+00']);
        $oldest = $this->quote('Oudste', ['status' => 'akkoord', 'responded_at' => '2026-06-01 09:00:00+00']);
        $this->quote('Nog open', ['status' => 'verzonden']);
        $this->quote('Gearchiveerd', ['status' => 'akkoord', 'archived_at' => '2026-06-02 09:00:00+00']);

        // The one waiting longest first; the link opens the same quotes as the task counts.
        $task = $this->task('offerte-opvolgen');
        $this->assertSame([2, '/offertes?status=opvolgen&alle=1'], [$task['count'], $task['route']]);
        $this->assertSame(['/offertes/'.$oldest, '/offertes/'.$newest], array_column($task['items'], 'route'));
        $this->assertStringContainsString('Akkoord op 1 jun 2026', $task['items'][0]['meta']);
        $this->assertEqualsCanonicalizing([$oldest, $newest], $this->listed('status=opvolgen'));

        // Only a deposit invoice or cancelled work still leaves something to do; a real order, work order or invoice does not.
        $this->made('invoices', $oldest, ['deposit' => '{"quote_number":"O1"}']);
        $this->made('work_orders', $oldest, ['status' => 'geannuleerd']);
        $this->made('web_orders', $oldest, ['status' => 'geannuleerd']);
        $this->made('invoices', $oldest, ['credited_at' => now()]);
        $this->assertContains($oldest, $this->listed('status=opvolgen'));
        foreach (['work_orders', 'invoices'] as $table) {
            $id = $this->made($table, $oldest);
            $this->assertSame([$newest], $this->listed('status=opvolgen'), $table);
            DB::table($table)->where('id', $id)->delete();
        }
        DB::table('web_orders')->where('quote_id', $oldest)->update(['status' => 'nieuw']);
        $this->assertSame([$newest], $this->listed('status=opvolgen'));
        $this->assertSame(1, $this->task('offerte-opvolgen')['count']);
    }

    public function test_without_all_quotes_the_task_counts_only_the_own_ones(): void
    {
        $other = User::factory()->admin()->create();
        $seller = User::factory()->withRights('offertes.bewerken')->create();
        $this->quote('Van een ander', ['status' => 'akkoord', 'responded_at' => now(), 'owner_id' => $other->id]);
        $this->actingAs($seller);
        $this->assertNotContains('offerte-opvolgen', $this->taskKeys());

        $this->quote('Eigen', ['status' => 'akkoord', 'responded_at' => now(), 'owner_id' => $seller->id]);
        $this->assertSame(1, $this->task('offerte-opvolgen')['count']);

        $this->actingAs(User::factory()->withRights('offertes.inzien')->create());
        $this->assertNotContains('offerte-opvolgen', $this->taskKeys());
    }

    public function test_the_list_filters_on_expired_and_almost_expired(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $yesterday = $this->quote('Gisteren', ['status' => 'verzonden', 'valid_until' => '2026-06-14']);
        $today = $this->quote('Vandaag', ['status' => 'verzonden', 'valid_until' => '2026-06-15']);
        $week = $this->quote('Een week', ['status' => 'verzonden', 'valid_until' => '2026-06-22']);
        $this->quote('Later', ['status' => 'verzonden', 'valid_until' => '2026-06-23']);
        $this->quote('Concept', ['status' => 'concept', 'valid_until' => '2026-06-14']);

        $this->assertSame([$yesterday], $this->listed('status=verlopen'));
        $this->assertEqualsCanonicalizing([$today, $week], $this->listed('status=verloopt'));
        $this->getJson('/api/quotes?status=onzin')->assertUnprocessable();
    }

    public function test_the_validity_of_several_quotes_is_extended_and_an_answered_one_is_named(): void
    {
        (new Settings)->set('quoting', ['valid_days' => 30]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $expired = $this->quote('Verlopen', ['status' => 'verzonden', 'valid_until' => '2026-05-01']);
        $longer = $this->quote('Langer', ['status' => 'concept', 'valid_until' => '2026-12-31']);
        $accepted = $this->quote('Akkoord', ['status' => 'akkoord', 'valid_until' => '2026-05-01']);
        $number = Quote::query()->whereKey($accepted)->value('number');

        $this->postJson('/api/quotes/extend', ['ids' => [$expired, $longer, $accepted]])->assertOk()->assertExactJson(['extended' => 2, 'skipped' => [$number]]);
        $this->assertSame('2026-07-15', $this->row($expired)->valid_until->toDateString());
        $this->assertSame('2026-12-31', $this->row($longer)->valid_until->toDateString(), 'never shorter');
        $this->assertSame('2026-05-01', $this->row($accepted)->valid_until->toDateString());

        $this->postJson('/api/quotes/extend', ['ids' => []])->assertUnprocessable();
        $this->postJson('/api/quotes/extend', ['ids' => ['x']])->assertUnprocessable();

        // Someone else's quote: skipped, without telling that it exists.
        $this->actingAs(User::factory()->withRights('offertes.bewerken')->create());
        Quote::query()->whereKey($expired)->update(['valid_until' => '2026-05-01']);
        $this->postJson('/api/quotes/extend', ['ids' => [$expired]])->assertOk()->assertExactJson(['extended' => 0, 'skipped' => []]);
        $this->assertSame('2026-05-01', $this->row($expired)->valid_until->toDateString());
        $this->actingAs(User::factory()->withRights('offertes.inzien')->create());
        $this->postJson('/api/quotes/extend', ['ids' => [$expired]])->assertForbidden();
    }

    public function test_a_concept_takes_over_todays_article_prices_and_leaves_typed_prices(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $pump = $this->article('POMP', 100, ['sale_price_cents' => 10000]);
        $valve = $this->article('KLEP', 100, ['sale_price_cents' => 2000]);
        $line = static fn (string $id, string $code, int $cents, bool $manual): array => ['article_id' => $id, 'code' => $code, 'description' => $code, 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => $cents, 'price_manual' => $manual, 'vat_rate' => 21, 'section' => 'materiaal'];
        $id = $this->create(['kind' => 'handel', 'lines' => [
            $line($pump->id, 'POMP', 10000, false), $line($valve->id, 'KLEP', 1500, true), $line($valve->id, 'KLEP@DOOS', 1800, false),
        ]]);
        $this->getJson('/api/quotes/'.$id.'/prices')->assertOk()->assertExactJson(['changed' => 0, 'difference_cents' => 0]);

        $pump->forceFill(['sale_price_cents' => 12500])->save();
        $this->getJson('/api/quotes/'.$id.'/prices')->assertOk()->assertExactJson(['changed' => 1, 'difference_cents' => 5000]);
        $this->postJson('/api/quotes/'.$id.'/prices')->assertOk()
            ->assertJsonPath('lines.0.unit_price_cents', 12500)->assertJsonPath('lines.0.price_manual', false)
            ->assertJsonPath('lines.1.unit_price_cents', 1500)->assertJsonPath('lines.2.unit_price_cents', 1800)->assertJsonPath('excl_cents', 25000 + 3000 + 3600);
        $this->getJson('/api/quotes/'.$id.'/prices')->assertOk()->assertJsonPath('changed', 0);

        // The customer already has a sent quote: its prices stay until it is a concept again.
        $pump->forceFill(['sale_price_cents' => 13000])->save();
        Quote::query()->whereKey($id)->update(['status' => 'verzonden']);
        $this->getJson('/api/quotes/'.$id.'/prices')->assertOk()->assertJsonPath('changed', 0);
        $this->postJson('/api/quotes/'.$id.'/prices')->assertConflict()->assertJsonPath('code', 'prices_concept_only');

        $this->actingAs(User::factory()->withRights('offertes.bewerken')->create());
        $this->getJson('/api/quotes/'.$id.'/prices')->assertNotFound();
        $this->postJson('/api/quotes/'.$id.'/prices')->assertNotFound();
    }

    public function test_todays_prices_reach_the_posts_and_the_parts_that_are_not_placed_yet(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $pipe = $this->article('PE.25', 100, ['sale_price_cents' => 200]);
        $part = static fn (int $cents, bool $manual): array => ['kind' => 'artikel', 'article_id' => $pipe->id, 'code' => 'PE.25', 'description' => 'Leiding', 'quantity' => '10', 'unit_price_cents' => $cents, 'price_manual' => $manual];
        $id = $this->create(['kind' => 'installatie', 'installation' => ['travel' => ['mode' => 'niet'], 'unplaced' => [$part(200, false)]], 'lines' => [
            ['description' => 'Leidingwerk', 'quantity' => '1', 'unit_price_cents' => 0, 'vat_rate' => 21, 'section' => 'post', 'post' => ['kind' => 'materiaal_werk', 'parts' => [$part(200, false), $part(150, true)]]],
        ]]);
        $today = $this->getJson('/api/quotes/articles?search=PE.25&kind=installatie')->assertOk()->json('data.0.unit_price_cents');
        $this->assertIsInt($today);
        $this->postJson('/api/quotes/'.$id.'/prices')->assertOk();
        $before = $this->row($id)->excl_cents;

        $pipe->forceFill(['sale_price_cents' => 300])->save();
        $answer = $this->getJson('/api/quotes/'.$id.'/prices')->assertOk()->assertJsonPath('changed', 2);
        $this->assertSame(1000, $answer->json('difference_cents'), 'only the placed part counts in the total');
        $this->postJson('/api/quotes/'.$id.'/prices')->assertOk()->assertJsonPath('lines.0.post.parts.1.unit_price_cents', 150);
        $this->assertSame($before + 1000, $this->row($id)->excl_cents);
    }

    public function test_the_quote_tells_when_the_next_reminder_goes_out_and_can_be_left_alone(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->create();
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('follow_up', null);

        app(Modules::class)->update(['offerte-opvolging' => true]);
        $this->putJson('/api/admin/quote-follow-up', ['enabled' => true, 'after_days' => 7, 'max_reminders' => 2])->assertOk();
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('follow_up', ['last_at' => null, 'next_on' => null, 'off' => false]);
        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'klant@example.com'])->assertOk();
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('follow_up.next_on', '2026-06-22');

        $this->putJson('/api/quotes/'.$id.'/follow-up', ['off' => true])->assertOk()->assertJsonPath('follow_up', ['last_at' => null, 'next_on' => null, 'off' => true]);
        CarbonImmutable::setTestNow('2026-06-23 10:00:00');
        $this->assertSame(['sent' => 0, 'skipped' => 0, 'failed' => 0], app(QuoteFollowUps::class)->run());

        // Switched on again it is due at once, and then the page shows what really went out.
        $this->putJson('/api/quotes/'.$id.'/follow-up', ['off' => false])->assertOk()->assertJsonPath('follow_up.next_on', '2026-06-23');
        $this->assertSame(1, app(QuoteFollowUps::class)->run()['sent']);
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('follow_up', ['last_at' => '2026-06-23T10:00:00Z', 'next_on' => '2026-06-30', 'off' => false]);

        // No date the round would not keep: the quote expires before it.
        Quote::query()->whereKey($id)->update(['valid_until' => '2026-06-29']);
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('follow_up.next_on', null);
        CarbonImmutable::setTestNow('2026-07-01 10:00:00');
        $this->assertSame(['sent' => 0, 'skipped' => 1, 'failed' => 0], app(QuoteFollowUps::class)->run());
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('follow_up.last_at', '2026-06-23T10:00:00Z');

        $this->putJson('/api/quotes/'.$id.'/follow-up', [])->assertUnprocessable();
        $this->actingAs(User::factory()->withRights('offertes.bewerken')->create());
        $this->putJson('/api/quotes/'.$id.'/follow-up', ['off' => true])->assertNotFound();
    }

    public function test_the_new_routes_need_a_sign_in_the_right_and_the_own_company(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->create();
        $routes = [['PUT', '/follow-up', ['off' => true]], ['GET', '/prices', []], ['POST', '/prices', []], ['POST', '/restore', []]];
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/quotes/extend', ['ids' => [$id]])->assertUnauthorized();
        foreach ($routes as [$method, $path, $body]) {
            $this->json($method, '/api/quotes/'.$id.$path, $body)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRights('offertes.inzien')->create());
        $this->putJson('/api/quotes/'.$id.'/follow-up', ['off' => true])->assertForbidden();
        $this->postJson('/api/quotes/'.$id.'/prices')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        DB::table('quotes')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id, 'deleted_at' => now()]);
        $this->postJson('/api/quotes/'.$id.'/restore')->assertNotFound();
        DB::table('quotes')->where('id', $id)->update(['deleted_at' => null]);
        $before = DB::table('quotes')->where('id', $id)->value('valid_until');
        foreach ($routes as [$method, $path, $body]) {
            $this->json($method, '/api/quotes/'.$id.$path, $body)->assertNotFound();
        }
        $this->postJson('/api/quotes/extend', ['ids' => [$id]]);
        $this->assertSame($before, DB::table('quotes')->where('id', $id)->value('valid_until'));
    }

    public function test_a_deleted_quote_can_be_found_and_brought_back(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->create();
        $this->postJson('/api/quotes/'.$id.'/share')->assertOk();
        $this->deleteJson('/api/quotes/'.$id)->assertNoContent();
        $this->assertSame([], $this->listed('archive=toon'));
        $this->assertSame([$id], $this->listed('archive=verwijderd'));

        $this->actingAs(User::factory()->withRights('offertes.bewerken', 'offertes.alle')->create());
        $this->getJson('/api/quotes?archive=verwijderd')->assertUnprocessable();
        $this->postJson('/api/quotes/'.$id.'/restore')->assertForbidden();
        $this->actingAs(User::factory()->withRights('offertes.volledig')->create());
        $this->assertSame([], $this->listed('archive=verwijderd'), 'only the own quotes');
        $this->postJson('/api/quotes/'.$id.'/restore')->assertNotFound();

        $this->actingAs(User::factory()->admin()->create());
        // The old link was withdrawn for good, so an address someone kept does not open the quote again.
        $this->postJson('/api/quotes/'.$id.'/restore')->assertOk()->assertJsonPath('deleted_at', null)->assertJsonPath('share.active', false);
        $this->assertSame([$id], $this->listed(''));
        $this->postJson('/api/quotes/'.$id.'/restore')->assertNotFound();
    }

    public function test_the_customer_asks_for_a_new_quote_once_after_the_old_one_expired(): void
    {
        $owner = User::factory()->admin()->create();
        $this->actingAs($owner);
        $id = $this->create();
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);
        $token = ['X-Offerte-Token' => Str::after($url, '#t=')];
        $this->getJson('/api/public/quote', $token)->assertOk()->assertJsonPath('can_request_renewal', false);
        $this->postJson('/api/public/quote/renewal', [], $token)->assertConflict();
        $this->postJson('/api/public/quote/renewal')->assertNotFound();

        Quote::query()->whereKey($id)->update(['valid_until' => '2026-06-10']);
        $this->getJson('/api/public/quote', $token)->assertOk()->assertJsonPath('can_request_renewal', true)->assertJsonPath('renewal_requested', false);
        $this->postJson('/api/public/quote/renewal', [], $token)->assertOk()->assertJsonPath('can_request_renewal', false)->assertJsonPath('renewal_requested', true);
        $this->postJson('/api/public/quote/renewal', [], $token)->assertOk();
        Mail::assertQueued(QuoteDecisionMail::class, 1);
        Mail::assertQueued(QuoteDecisionMail::class, static fn (QuoteDecisionMail $mail): bool => $mail->hasTo($owner->email) && str_contains($mail->text, '/app/offertes/'.$id) && ! str_contains($mail->text, '#t='));
        $this->assertSame('/offertes/'.$id, $this->task('offerte-vernieuwen')['items'][0]['route']);
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('renewal_requested_at', '2026-06-15T10:00:00Z');

        // A longer validity answers the request as well, and a new one can follow when that passes too.
        $this->postJson('/api/quotes/extend', ['ids' => [$id]])->assertOk();
        $this->assertNotContains('offerte-vernieuwen', $this->taskKeys());
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('renewal_requested_at', null);
        CarbonImmutable::setTestNow('2026-10-01 10:00:00');
        Quote::query()->whereKey($id)->update(['valid_until' => '2026-09-25']);
        $this->postJson('/api/public/quote/renewal', [], $token)->assertOk();
        Mail::assertQueued(QuoteDecisionMail::class, 2);

        $this->postJson('/api/quotes/'.$id.'/copy')->assertCreated()->assertJsonPath('status', 'concept')->assertJsonPath('renewal_requested_at', null);
        $this->assertNotContains('offerte-vernieuwen', $this->taskKeys());
    }

    public function test_the_company_gets_the_request_when_the_owner_left(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        (new Settings)->set('quoteProfile', ['companyName' => 'AquaTech', 'email' => 'info@example.nl']);
        $id = $this->create();
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);
        $gone = User::factory()->admin()->create(['disabled_at' => now()]);
        Quote::query()->whereKey($id)->update(['valid_until' => '2026-06-10', 'owner_id' => $gone->id]);

        $this->postJson('/api/public/quote/renewal', [], ['X-Offerte-Token' => Str::after($url, '#t=')])->assertOk();
        Mail::assertQueued(QuoteDecisionMail::class, static fn (QuoteDecisionMail $mail): bool => $mail->hasTo('info@example.nl'));
    }

    /** @param  array<string, mixed>  $draft */
    private function create(array $draft = []): string
    {
        $id = $this->postJson('/api/quotes', $draft + [
            'title' => 'Beregening', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal']],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * A bare quote in a given state.
     *
     * @param  array<string, mixed>  $fields
     */
    private function quote(string $title, array $fields): string
    {
        $quote = new Quote;
        $quote->forceFill(['number' => 'O2026-'.Str::upper(Str::random(6)), 'title' => $title, 'owner_id' => auth()->id(), 'customer' => ['name' => $title], 'customer_name' => $title,
            'quote_date' => '2026-05-01', 'valid_until' => '2026-07-01', 'vat_breakdown' => [], ...$fields])->save();

        return $quote->id;
    }

    /** @param  array<string, mixed>  $fields */
    private function made(string $table, string $quoteId, array $fields = []): string
    {
        $id = (string) Str::uuid();
        DB::table($table)->insert([
            'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'quote_id' => $quoteId, 'number' => 'X-'.Str::random(8), 'created_at' => now(), 'updated_at' => now(),
            ...match ($table) {
                'invoices' => ['status' => 'definitief', 'kind' => 'factuur', 'invoice_date' => '2026-06-15', 'due_date' => '2026-06-29', 'customer' => '{}', 'customer_name' => 'Jan Tuin', 'vat_breakdown' => '[]', 'finalized_at' => now()],
                'work_orders' => ['status' => 'open', 'customer_name' => 'Jan Tuin', 'data' => '{}', 'customer' => '{}'],
                default => ['customer_group' => 'particulier', 'status' => 'nieuw', 'payment_method' => 'online', 'name' => 'Jan Tuin', 'email' => 'jan@example.com', 'address' => '{}', 'shipping_method' => 'dpd', 'prices_excl' => false, 'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210],
            }, ...$fields,
        ]);

        return $id;
    }

    private function row(string $id): Quote
    {
        return Quote::query()->select(Quote::COLUMNS)->whereKey($id)->firstOrFail();
    }

    /** @return list<mixed> */
    private function listed(string $query): array
    {
        $data = $this->getJson('/api/quotes?'.$query)->assertOk()->json('data');
        $this->assertIsArray($data);

        return array_column($data, 'id');
    }

    /** @return list<array{key: string, count: int, route: string, items: list<array{label: string, meta: string, route: string}>}> */
    private function tasks(): array
    {
        /** @var list<array{key: string, count: int, route: string, items: list<array{label: string, meta: string, route: string}>}> $tasks */
        $tasks = $this->getJson('/api/tasks')->assertOk()->json('tasks');

        return $tasks;
    }

    /** @return list<string> */
    private function taskKeys(): array
    {
        return array_column($this->tasks(), 'key');
    }

    /** @return array{key: string, count: int, route: string, items: list<array{label: string, meta: string, route: string}>} */
    private function task(string $key): array
    {
        foreach ($this->tasks() as $task) {
            if ($task['key'] === $key) {
                return $task;
            }
        }
        $this->fail('No task '.$key);
    }
}
