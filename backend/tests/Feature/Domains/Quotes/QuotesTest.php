<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceMail;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\VatChecker;
use App\Domains\Planner\Plan;
use App\Domains\PriceAgreements\CustomerPriceAgreement;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteAccepted;
use App\Domains\Quotes\QuoteMail;
use App\Domains\Quotes\QuoteSender;
use App\Domains\Settings\Settings;
use App\Domains\Team\Role;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\ConfiguresMail;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * The quotes API (ADR 0070): numbering, totals, own quotes only, lock after acceptance, link and the answer of the
 * customer, PDF, mail, invoice and deposit invoice.
 */
final class QuotesTest extends TestCase
{
    use ConfiguresMail;
    use FakesPdok;
    use RefreshDatabase;
    use StockTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        $this->configureMail();
    }

    public function test_customer_and_delivery_address_must_be_exactly_the_bag_address(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $unknown = ['customer' => ['name' => 'Jan Tuin', 'address' => "Dorpsstraat 1\n8071 AA Nunspeet"]] + $this->draft();
        $this->postJson('/api/quotes', $unknown)->assertUnprocessable()->assertJsonValidationErrors('customer.address');

        $delivery = $this->draft() + ['delivery_same' => false, 'delivery_address' => "Hoofdstraat 99\n8071 AB Nunspeet"];
        $this->postJson('/api/quotes', $delivery)->assertUnprocessable()->assertJsonValidationErrors('delivery_address');

        $good = $this->draft() + ['delivery_same' => false, 'delivery_address' => "Amersfoortseweg 5\n3811 AB Amersfoort"];
        $this->postJson('/api/quotes', $good)->assertCreated();
    }

    public function test_an_unchanged_address_stays_valid_when_the_bag_is_down_and_the_customer_card_address_is_accepted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $draft = $this->draft();
        $id = $this->id($this->postJson('/api/quotes', $draft)->assertCreated());

        $this->pdokDown = true;
        $this->putJson('/api/quotes/'.$id, $draft)->assertOk();

        $changed = ['customer' => ['name' => 'Jan Tuin', 'address' => "Amersfoortseweg 5\n3811 AB Amersfoort"]] + $draft;
        $this->putJson('/api/quotes/'.$id, $changed)->assertUnprocessable()->assertJsonValidationErrors('customer.address');
    }

    public function test_a_foreign_address_is_accepted_only_with_a_valid_foreign_vat_number_and_at_most_20_vies_questions_a_minute(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $vies = ['valid' => true, 'name' => 'Jardin SA', 'requestIdentifier' => 'WAPIAAAAZ1x2y3'];
        Http::fake([VatChecker::URL => function () use (&$vies) {
            return Http::response($vies);
        }]);
        $foreign = ['customer' => ['name' => 'Jardin SA', 'address' => "Rue de la Paix 1\n75002 Paris", 'vat_number' => 'FR40303265045']] + $this->draft();

        $this->postJson('/api/quotes', $foreign)->assertCreated();

        $vies['valid'] = false;
        $this->postJson('/api/quotes', $foreign)->assertUnprocessable()->assertJsonValidationErrors('customer.address');

        $withoutNumber = ['customer' => ['name' => 'Jardin SA', 'address' => "Rue de la Paix 1\n75002 Paris"]] + $this->draft();
        $this->postJson('/api/quotes', $withoutNumber)->assertUnprocessable()->assertJsonValidationErrors('customer.address');

        // The valid answers stop at the limit: from the 21st question on the BAG rule applies and a foreign address is refused.
        $vies['valid'] = true;
        for ($question = 0; $question < 25; $question++) {
            $status = $this->postJson('/api/quotes', $foreign)->status();
            if ($question < 17) {
                $this->assertSame(201, $status, 'question '.$question);
            }
        }
        $this->postJson('/api/quotes', $foreign)->assertUnprocessable()->assertJsonValidationErrors('customer.address');
    }

    public function test_routes_need_sign_in_and_the_right_offertes(): void
    {
        $this->getJson('/api/quotes')->assertUnauthorized();
        $this->postJson('/api/quotes', $this->draft())->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/quotes')->assertForbidden();
        $this->getJson('/api/quotes/'.$id)->assertForbidden();
        $this->getJson('/api/quotes/'.$id.'/pdf')->assertForbidden();
        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'a@example.com'])->assertForbidden();

        // Quote rights but not instellingen: settings can be read, not saved; no invoice without facturen.
        $this->actingAs(User::factory()->withRights('offertes.volledig', 'offertes.alle')->create());
        // Internal cost per hour and margin norm only with nacalculatie.
        $settings = $this->getJson('/api/quotes/settings')->assertOk()->assertJsonPath('hourly_cost_cents', null)->assertJsonPath('min_margin_bp', null)->json();
        $this->assertIsArray($settings);
        $this->putJson('/api/quotes/settings', [...$settings, 'hourly_cost_cents' => 0, 'min_margin_bp' => 0])->assertForbidden();
        $this->postJson('/api/quotes/'.$id.'/invoice')->assertForbidden();
    }

    public function test_without_offertes_alle_only_own_quotes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $other = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());

        $role = new Role;
        $role->forceFill(['key' => 'verkoper', 'name' => 'Verkoper', 'kind' => 'medewerker', 'rights' => ['offertes.volledig', 'offertes.versturen'], 'locked' => false, 'is_default' => false])->save();
        $this->actingAs(User::factory()->withRole('verkoper')->withTwoFactor()->create());
        $own = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());

        $this->getJson('/api/quotes')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $own);
        $this->getJson('/api/quotes/'.$other)->assertNotFound();
        $this->putJson('/api/quotes/'.$other, $this->draft())->assertNotFound();
        $this->getJson('/api/quotes/'.$own)->assertOk();
    }

    public function test_list_has_stats_and_can_be_limited_to_own_quotes_and_the_archive(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $mine = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $this->postJson('/api/quotes/'.$mine.'/archive', ['archived' => true])->assertOk();
        $this->postJson('/api/quotes', $this->draft())->assertCreated();

        $this->getJson('/api/quotes')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('stats.open_count', 1)->assertJsonPath('stats.won_count', 0)->assertJsonPath('stats.open_cents', 10750);
        $this->getJson('/api/quotes?archive=toon')->assertJsonPath('total', 2)->assertJsonPath('stats.open_count', 2);
        $this->getJson('/api/quotes?archive=alleen')->assertJsonPath('total', 1);
        $this->getJson('/api/quotes?archived=1')->assertJsonPath('total', 1);

        // Another user's quote is only in the list while "all users" is on.
        DB::table('quotes')->where('id', $mine)->update(['owner_id' => User::factory()->admin()->create()->id]);
        $this->getJson('/api/quotes?archive=toon&all=0')->assertJsonPath('total', 1);
        $this->getJson('/api/quotes?archive=toon&all=1')->assertJsonPath('total', 2);
    }

    public function test_the_list_sorts_on_a_chosen_column_and_refuses_an_unknown_one(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $second = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        DB::table('quotes')->where('id', $first)->update(['excl_cents' => 100]);
        DB::table('quotes')->where('id', $second)->update(['excl_cents' => 900]);

        $this->getJson('/api/quotes?sort=excl&dir=asc')->assertOk()->assertJsonPath('data.0.id', $first);
        $this->getJson('/api/quotes?sort=excl&dir=desc')->assertOk()->assertJsonPath('data.0.id', $second);
        $this->getJson('/api/quotes?sort=owner_id')->assertUnprocessable();
    }

    /** Melding: TAK-0434. */
    public function test_a_reopened_draft_keeps_the_reverse_charge_choice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = new Customer;
        $customer->forceFill(['name' => 'Tuin GmbH', 'vat_number' => 'DE123456789', 'vat_status' => 'geldig'])->save();
        $draft = [...$this->draft(), 'customer_id' => $customer->id];
        $id = $this->id($this->postJson('/api/quotes', [...$draft, 'vat_reverse_charge' => true])->assertCreated());

        $on = $this->getJson('/api/quotes/'.$id)->assertOk()
            ->assertJsonPath('reverse_charge_allowed', true)->assertJsonPath('vat_reverse_charge', true)->assertJsonPath('vat_cents', 0);
        $this->putJson('/api/quotes/'.$id, [...$draft, 'vat_reverse_charge' => $on->json('vat_reverse_charge')])->assertOk()->assertJsonPath('vat_cents', 0);

        $this->putJson('/api/quotes/'.$id, [...$draft, 'vat_reverse_charge' => false])->assertOk();
        $off = $this->getJson('/api/quotes/'.$id)->assertOk()
            ->assertJsonPath('reverse_charge_allowed', true)->assertJsonPath('vat_reverse_charge', false);
        $this->assertGreaterThan(0, $off->json('vat_cents'));

        foreach ([['DE123456789', 'onbereikbaar'], ['NL123456789B01', 'geldig'], [null, null]] as [$number, $status]) {
            $customer->forceFill(['vat_number' => $number, 'vat_status' => $status])->save();
            $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('reverse_charge_allowed', false);
        }
    }

    public function test_unknown_or_foreign_quote_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $foreign = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        DB::table('quotes')->where('id', $foreign)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        foreach ([(string) Str::uuid(), $foreign] as $id) {
            $this->getJson('/api/quotes/'.$id)->assertNotFound();
            $this->putJson('/api/quotes/'.$id, $this->draft())->assertNotFound();
            $this->deleteJson('/api/quotes/'.$id)->assertNotFound();
            $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertNotFound();
            $this->postJson('/api/quotes/'.$id.'/copy')->assertNotFound();
            $this->postJson('/api/quotes/'.$id.'/share')->assertNotFound();
            $this->getJson('/api/quotes/'.$id.'/pdf')->assertNotFound();
            $this->getJson('/api/quotes/'.$id.'/mail')->assertNotFound();
            $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'a@example.com'])->assertNotFound();
            $this->postJson('/api/quotes/'.$id.'/invoice')->assertNotFound();
        }
        $this->getJson('/api/quotes')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_wrong_input_gives_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $line = ['description' => 'X', 'quantity' => '1', 'unit_price_cents' => 100, 'vat_rate' => 21, 'section' => 'materiaal'];

        $this->postJson('/api/quotes', [...$this->draft(), 'lines' => [[...$line, 'quantity' => '1,234']]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->postJson('/api/quotes', [...$this->draft(), 'lines' => [[...$line, 'section' => 'iets']]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.section');
        $this->postJson('/api/quotes', [...$this->draft(), 'lines' => [[...$line, 'article_id' => (string) Str::uuid()]]])->assertUnprocessable()->assertJsonValidationErrors('lines.0.article_id');
        $this->postJson('/api/quotes', [...$this->draft(), 'customer_id' => (string) Str::uuid()])->assertUnprocessable()->assertJsonValidationErrors('customer_id');
        $this->postJson('/api/quotes', [...$this->draft(), 'vat_reverse_charge' => true])->assertUnprocessable()->assertJsonValidationErrors('vat_reverse_charge');
        $this->postJson('/api/quotes', [...$this->draft(), 'deposit' => ['on' => true, 'type' => 'iets']])->assertUnprocessable()->assertJsonValidationErrors('deposit.type');
    }

    public function test_numbers_totals_options_and_preview(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->postJson('/api/quotes', $this->draft())->assertCreated();
        $year = now('Europe/Amsterdam')->format('Y');
        $first->assertJsonPath('number', 'OF-'.$year.'-0001')
            ->assertJsonPath('status', 'concept')
            // 2 x 12,50 (21%) + 1,5 hour x 55,00 (21%) = 107,50 excl; the unselected option does not count.
            ->assertJsonPath('subtotal_cents', 10750)
            ->assertJsonPath('vat_cents', 2258)
            ->assertJsonPath('total_cents', 13008)
            ->assertJsonPath('intro', fn (?string $intro): bool => $intro !== null && $intro !== '')
            ->assertJsonPath('lines.2.optional', true)
            ->assertJsonPath('sections.0.section', 'materiaal');
        $this->postJson('/api/quotes', $this->draft())->assertJsonPath('number', 'OF-'.$year.'-0002');

        $this->postJson('/api/quotes/preview', [...$this->draft(), 'discount_type' => 'pct', 'discount_bp' => 1000, 'deposit' => ['on' => true, 'type' => 'pct', 'bp' => 3000, 'cents' => 0]])
            ->assertOk()->assertJsonPath('discount_total_cents', 1075)->assertJsonPath('excl_cents', 9675)
            ->assertJsonPath('lines.0.amount_cents', 2500)->assertJsonPath('deposit_amount_cents', (int) round(11707 * 0.3));

        // A deleted quote keeps its number.
        $id = $this->id($first);
        $this->deleteJson('/api/quotes/'.$id)->assertNoContent();
        $this->getJson('/api/quotes/'.$id)->assertNotFound();
        $this->postJson('/api/quotes', $this->draft())->assertJsonPath('number', 'OF-'.$year.'-0003');
    }

    public function test_a_quote_that_changed_meanwhile_is_not_overwritten(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $opened = $this->postJson('/api/quotes', $this->draft())->assertCreated();
        $url = '/api/quotes/'.$this->id($opened);
        $draft = [...$this->draft(), 'draft_version' => $opened->json('draft_version')];

        // A status or a link is no change of the content; a note of a colleague is.
        $this->postJson($url.'/share')->assertOk()->assertJsonPath('draft_version', $opened->json('draft_version'));
        $saved = $this->putJson($url, [...$draft, 'internal_note' => 'Van een collega'])->assertOk();
        $this->assertNotSame($opened->json('draft_version'), $saved->json('draft_version'));
        $this->putJson($url, [...$draft, 'title' => 'Oud scherm'])->assertConflict()->assertJsonPath('code', 'changed_elsewhere');
        $this->getJson($url)->assertJsonPath('internal_note', 'Van een collega');

        $this->putJson($url, [...$draft, 'title' => 'Nieuw', 'draft_version' => $saved->json('draft_version')])->assertOk()->assertJsonPath('title', 'Nieuw');
        // A caller without a version (the AI connector) saves as before.
        $this->putJson($url, $this->draft())->assertOk();
    }

    public function test_accepted_quote_is_locked_and_needs_confirmation_to_delete(): void
    {
        Event::fake([QuoteAccepted::class]);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());

        $quote = $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk()
            ->assertJsonPath('locked', true)->assertJsonPath('acceptance.via', 'medewerker');
        Event::assertDispatched(QuoteAccepted::class);
        $this->putJson('/api/quotes/'.$id, $this->draft())->assertConflict()->assertJsonPath('code', 'locked');
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'concept'])->assertConflict();

        $number = $quote->json('number');
        $this->assertIsString($number);
        $this->deleteJson('/api/quotes/'.$id)->assertConflict()->assertJsonPath('code', 'confirm_required');
        $copy = $this->postJson('/api/quotes/'.$id.'/copy')->assertCreated()->assertJsonPath('status', 'concept')->assertJsonPath('locked', false);
        $this->assertNotSame($number, $copy->json('number'));
        $this->deleteJson('/api/quotes/'.$id.'?confirm='.urlencode($number))->assertNoContent();
    }

    public function test_link_and_answer_of_the_customer(): void
    {
        Event::fake([QuoteAccepted::class]);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $shared = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->assertJsonPath('status', 'verzonden')->assertJsonPath('share.active', true);
        $url = $shared->json('share.url');
        $this->assertIsString($url);
        $token = substr($url, (int) strpos($url, '#t=') + 3);
        // Sharing again keeps the same link.
        $this->postJson('/api/quotes/'.$id.'/share')->assertJsonPath('share.url', $url);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/public/quote')->assertNotFound();
        $this->getJson('/api/public/quote', ['X-Offerte-Token' => 'onbekend-maar-lang-genoeg-123'])->assertNotFound();
        $public = $this->getJson('/api/public/quote', ['X-Offerte-Token' => $token])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('can_respond', true)
            ->assertJsonMissingPath('lines.0.note')
            ->assertJsonMissingPath('internal_note');
        $version = $public->json('version');
        $optionKey = $public->json('lines.2.key');
        $this->assertIsString($optionKey);

        $this->postJson('/api/public/quote/preview', ['options' => [$optionKey]], ['X-Offerte-Token' => $token])->assertOk()->assertJsonPath('subtotal_cents', 12750);
        $this->get('/api/public/quote/pdf', ['X-Offerte-Token' => $token])->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $answer = ['answer' => 'akkoord', 'name' => 'Jan Tuin', 'terms' => true, 'signature' => self::signature(), 'options' => [$optionKey], 'version' => $version];
        $this->postJson('/api/public/quote/respond', [...$answer, 'signature' => null], ['X-Offerte-Token' => $token])->assertUnprocessable()->assertJsonValidationErrors('signature');
        $this->postJson('/api/public/quote/respond', [...$answer, 'terms' => false], ['X-Offerte-Token' => $token])->assertUnprocessable()->assertJsonValidationErrors('terms');
        $this->postJson('/api/public/quote/respond', [...$answer, 'version' => 'oud'], ['X-Offerte-Token' => $token])->assertConflict()->assertJsonPath('code', 'changed');
        $this->postJson('/api/public/quote/respond', $answer, ['X-Offerte-Token' => $token])->assertOk()
            ->assertJsonPath('status', 'akkoord')->assertJsonPath('acceptance.name', 'Jan Tuin')->assertJsonPath('total_cents', 15428);
        $this->postJson('/api/public/quote/respond', $answer, ['X-Offerte-Token' => $token])->assertConflict()->assertJsonPath('code', 'answered');
        Event::assertDispatched(QuoteAccepted::class);

        $this->assertNotNull(Quote::query()->whereKey($id)->value('viewed_at'));
        // A link that expired gets a new token when the quote is shared again, so a mail never carries a dead link.
        $this->actingAs(User::factory()->admin()->create());
        Quote::query()->whereKey($id)->update(['shared_at' => now()->subDays(400), 'valid_until' => now()->subDays(300)->toDateString()]);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/public/quote', ['X-Offerte-Token' => $token])->assertNotFound();
        $this->actingAs(User::factory()->admin()->create());
        $renewed = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($renewed);
        $this->assertNotSame($url, $renewed);
        // A withdrawn link no longer works.
        $this->deleteJson('/api/quotes/'.$id.'/share')->assertOk()->assertJsonPath('share.active', false);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/public/quote', ['X-Offerte-Token' => $token])->assertNotFound();
    }

    public function test_the_customer_link_is_only_given_to_who_may_send_the_quote(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);

        // The link shows every amount and can accept or decline, so reading or editing alone does not give it.
        $this->actingAs(User::factory()->withRights('offertes.inzien', 'offertes.alle')->create());
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('share.active', true)->assertJsonPath('share.url', null);
        $this->actingAs(User::factory()->withRights('offertes.inzien', 'offertes.alle', 'offertes.bewerken')->create());
        $this->postJson('/api/quotes/'.$id.'/archive', ['archived' => true])->assertOk()->assertJsonPath('share.url', null);

        $this->actingAs(User::factory()->withRights('offertes.inzien', 'offertes.alle', 'offertes.versturen')->create());
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('share.url', $url);
    }

    public function test_send_without_mail_server_is_refused_and_changes_nothing(): void
    {
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => '', 'services.microsoft_graph.client_id' => '', 'services.microsoft_graph.client_secret' => '']);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());

        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'klant@example.com'])
            ->assertStatus(409)->assertJsonPath('code', 'mail_not_configured');
        Mail::assertNothingQueued();
        $this->getJson('/api/quotes/'.$id)->assertOk()->assertJsonPath('status', 'concept')->assertJsonPath('sent_to', null);
    }

    public function test_pdf_and_mail_with_link(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());

        $pdf = $this->get('/api/quotes/'.$id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdf->getContent());
        $this->getJson('/api/quotes/'.$id.'/mail')->assertOk()->assertJsonPath('to', 'klant@example.com')
            ->assertJsonPath('subject', fn (string $subject): bool => str_contains($subject, 'OF-'));

        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'geen-adres'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'klant@example.com'])->assertOk()
            ->assertJsonPath('status', 'verzonden')->assertJsonPath('sent_to', 'klant@example.com')->assertJsonPath('share.active', true);
        Mail::assertQueued(QuoteMail::class, fn (QuoteMail $mail): bool => $mail->hasTo('klant@example.com') && str_contains($mail->text, '/app/offerte#t='));
    }

    public function test_sending_the_unchanged_draft_of_an_unshared_quote_has_the_real_link_and_no_placeholder(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());

        $draft = $this->getJson('/api/quotes/'.$id.'/mail')->assertOk();
        $text = $draft->json('text');
        $this->assertIsString($text);
        $this->assertStringContainsString(QuoteSender::LINK_PLACEHOLDER, $text);

        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'klant@example.com', 'subject' => $draft->json('subject'), 'text' => $text])->assertOk();
        Mail::assertQueued(QuoteMail::class, fn (QuoteMail $mail): bool => ! str_contains($mail->text, '(de link wordt')
            && substr_count($mail->text, '/app/offerte#t=') === 1);
    }

    public function test_mail_copy_preference_adds_a_bcc_to_the_sent_quote(): void
    {
        Mail::fake();
        $user = User::factory()->admin()->create(['email' => 'eigen@example.com', 'preferences' => ['mailCopy' => true]]);
        $this->actingAs($user);
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'klant@example.com'])->assertOk();
        Mail::assertQueued(QuoteMail::class, fn (QuoteMail $mail): bool => $mail->hasTo('klant@example.com') && $mail->hasBcc('eigen@example.com'));
    }

    public function test_no_automatic_deposit_invoice_while_its_module_part_is_off(): void
    {
        Mail::fake();
        app(Settings::class)->set('modules', ['aanbetaling-automatisch' => false]);
        $this->actingAs(User::factory()->admin()->create());
        $draft = [...$this->draft(), 'deposit' => ['on' => true, 'type' => 'amount', 'bp' => 3000, 'cents' => 5000]];
        $id = $this->id($this->postJson('/api/quotes', $draft)->assertCreated());

        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $this->assertSame(0, Invoice::query()->where('quote_id', $id)->count());
        // Making it by hand stays possible.
        $this->postJson('/api/quotes/'.$id.'/deposit-invoice')->assertCreated();
    }

    public function test_invoice_and_deposit_invoice_from_an_accepted_quote(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $draft = [...$this->draft(), 'deposit' => ['on' => true, 'type' => 'amount', 'bp' => 3000, 'cents' => 5000]];
        $id = $this->id($this->postJson('/api/quotes', $draft)->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'not_accepted');

        // Acceptance makes the deposit invoice right away (final and mailed), through the queued listener.
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $deposit = Invoice::query()->where('quote_id', $id)->firstOrFail();
        $this->assertSame(Invoice::FINAL, $deposit->status);
        $this->assertSame(5000, $deposit->total_cents);
        // Booked under revenue group overig, as in the old app (old invoice-core fromQuoteDeposit / fromWorkOrder).
        $this->assertSame(['overig'], $deposit->lines()->pluck('revenue_group')->unique()->values()->all());
        Mail::assertQueued(InvoiceMail::class);
        $this->getJson('/api/quotes/'.$id)->assertJsonPath('can_deposit_invoice', false)->assertJsonPath('invoices.0.deposit', true);
        $this->postJson('/api/quotes/'.$id.'/deposit-invoice')->assertConflict()->assertJsonPath('code', 'deposit_exists');

        // The final invoice deducts the deposit.
        $made = $this->postJson('/api/quotes/'.$id.'/invoice')->assertCreated();
        $invoiceId = $made->json('invoice_id');
        $this->assertIsString($invoiceId);
        $this->getJson('/api/invoices/'.$invoiceId)->assertOk()->assertJsonPath('total_cents', 13008 - 5000);
        $this->assertSame(['overig'], Invoice::query()->findOrFail($invoiceId)->lines()->where('is_deposit', true)->pluck('revenue_group')->all());
        $this->postJson('/api/quotes/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'already_invoiced');
        $this->deleteJson('/api/quotes/'.$id.'?confirm=x')->assertConflict()->assertJsonPath('code', 'has_invoice');
    }

    public function test_a_deposit_invoice_says_exactly_the_agreed_amount_and_the_final_invoice_deducts_it_to_the_cent(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        // 100,00 incl. 21% VAT has no whole-cent net amount: it used to come out as 99,99 (TAK-0192, F-03).
        $draft = [...$this->draft(), 'deposit' => ['on' => true, 'type' => 'amount', 'bp' => 3000, 'cents' => 10000]];
        $id = $this->id($this->postJson('/api/quotes', $draft)->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();

        $deposit = Invoice::query()->where('quote_id', $id)->whereNotNull('deposit')->firstOrFail();
        $this->assertTrue($deposit->prices_incl);
        $this->assertSame(10000, $deposit->total_cents);

        $invoiceId = $this->postJson('/api/quotes/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoiceId);
        $this->assertSame(13008, $deposit->total_cents + Invoice::query()->findOrFail($invoiceId)->total_cents);
    }

    public function test_work_order_from_an_accepted_quote_and_its_final_invoice(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        // By hand here: the automatic work order is covered in test_accepted_quote_gets_one_work_order_automatically.
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $this->postJson('/api/workorders', ['quote_id' => $id])->assertConflict()->assertJsonPath('code', 'not_accepted');

        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $made = $this->postJson('/api/workorders', ['quote_id' => $id])->assertCreated();
        $made->assertJsonPath('quote_id', $id);
        $workOrderId = $made->json('id');
        $this->assertIsString($workOrderId);

        // The invoice of the work order starts from the final invoice of the quote.
        $invoice = $this->postJson('/api/workorders/'.$workOrderId.'/invoice')->assertSuccessful()->json('invoice_id');
        $this->assertIsString($invoice);
        $this->getJson('/api/invoices/'.$invoice)->assertOk()->assertJsonPath('total_cents', 13008);
        // Never a second final invoice on the quote after the one of its work order.
        $this->postJson('/api/quotes/'.$id.'/invoice')->assertConflict()->assertJsonPath('code', 'already_invoiced');
    }

    public function test_accepted_quote_gets_one_work_order_automatically(): void
    {
        Mail::fake();
        $owner = User::factory()->admin()->create();
        $this->actingAs($owner);
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();

        $rows = DB::table('work_orders')->where('quote_id', $id)->get(['id', 'status', 'owner_id', 'planned_date']);
        $this->assertCount(1, $rows);
        $this->assertSame('open', $rows[0]->status);
        $this->assertSame($owner->id, $rows[0]->owner_id);
        $this->assertNull($rows[0]->planned_date);
        $this->assertSame(1, DB::table('audit_log')->where('event', 'werkorder_automatisch_aangemaakt')->count());
        // Never a second one, also not by hand.
        $this->postJson('/api/workorders', ['quote_id' => $id])->assertConflict()->assertJsonPath('code', 'has_work_order');

        // Switched off: no work order.
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $other = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $this->postJson('/api/quotes/'.$other.'/status', ['status' => 'akkoord'])->assertOk();
        $this->assertSame(0, DB::table('work_orders')->where('quote_id', $other)->count());
    }

    public function test_work_order_of_a_quote_that_was_invoiced_on_the_quote_is_not_invoiced_again(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $workOrderId = $this->postJson('/api/workorders', ['quote_id' => $id])->assertCreated()->json('id');
        $this->assertIsString($workOrderId);
        $this->postJson('/api/quotes/'.$id.'/invoice')->assertCreated();
        $this->postJson('/api/workorders/'.$workOrderId.'/invoice')->assertConflict()->assertJsonPath('code', 'already_invoiced');
        $this->assertSame(1, Invoice::query()->where('quote_id', $id)->count());
    }

    public function test_settings_and_lookups(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $settings = $this->getJson('/api/quotes/settings')->assertOk()->assertJsonPath('number_prefix', 'OF-')->assertJsonPath('hourly_cost_cents', 0)->json();
        $this->assertIsArray($settings);
        $this->putJson('/api/quotes/settings', [...$settings, 'valid_days' => 0])->assertUnprocessable()->assertJsonValidationErrors('valid_days');
        $this->putJson('/api/quotes/settings', [...$settings, 'number_prefix' => 'Q', 'valid_days' => 14])->assertOk()->assertJsonPath('valid_days', 14);
        $this->postJson('/api/quotes', $this->draft())->assertJsonPath('number', 'Q'.now('Europe/Amsterdam')->format('Y').'-0001');

        $customer = new Customer;
        $customer->forceFill(['name' => 'Piet Gras', 'company_name' => 'Gras BV', 'email' => 'piet@example.com', 'customer_group' => 'zakelijk'])->save();
        $this->getJson('/api/quotes/customers?q=gras')->assertOk()->assertJsonPath('data.0.id', $customer->id)
            ->assertJsonPath('data.0.name', 'Gras BV')->assertJsonPath('data.0.contact', 'Piet Gras');
        $article = $this->article('UD.KBI.20.12');
        $this->getJson('/api/quotes/articles?q=KBI')->assertOk()->assertJsonPath('data.0.code', 'UD.KBI.20.12')->assertJsonPath('data.0.unit_price_cents', 250);
        // With the quote's customer the price is that customer's price (Prijsafspraken: a net price on the article).
        $agreement = new CustomerPriceAgreement;
        $agreement->forceFill(['customer_id' => $customer->id, 'article_id' => $article->id, 'kind' => 'netto', 'net_price_cents' => 199])->save();
        $this->getJson('/api/quotes/articles?q=KBI&customer_id='.$customer->id)->assertOk()->assertJsonPath('data.0.unit_price_cents', 199);
        // An archived customer gets the sale price, as in the shop.
        $customer->forceFill(['archived_at' => now()])->save();
        $this->getJson('/api/quotes/articles?q=KBI&customer_id='.$customer->id)->assertOk()->assertJsonPath('data.0.unit_price_cents', 250);
        $customer->forceFill(['archived_at' => null])->save();
        $this->getJson('/api/quotes/articles?q=KBI&customer_id=nope')->assertUnprocessable();
        $this->getJson('/api/quotes/articles?q='.str_repeat('x', 101))->assertUnprocessable();

        // A quote with a known customer takes its payment term and language.
        $this->postJson('/api/quotes', [...$this->draft(), 'customer_id' => $customer->id])->assertCreated()->assertJsonPath('customer_id', $customer->id);
        $this->assertSame('', app(Settings::class)->string('appPublicUrl'));
    }

    /** A drawn signature: a real 1x1 PNG with a text chunk, so it is as large as a small drawing. */
    private static function signature(): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 6, 0, 0, 0))
            .$chunk('tEXt', 'Comment'."\0".str_repeat('handtekening ', 10))
            .$chunk('IDAT', (string) gzcompress("\0\0\0\0\0")).$chunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($png);
    }

    public function test_a_blank_quote_can_be_created_at_once(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/quotes', ['lines' => []])->assertCreated()->assertJsonPath('status', 'concept')->assertJsonPath('lines', []);
    }

    public function test_the_public_quote_shows_the_reference_and_only_the_design_line_of_the_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $plan = new Plan;
        $plan->forceFill(['owner_id' => $admin->id, 'title' => 'Achtertuin', 'address' => 'Geheimstraat 9', 'review_status' => Plan::APPROVED, 'data' => [
            'areas' => [['type' => 'lawn', 'pts' => [['x' => 0, 'y' => 0], ['x' => 10, 'y' => 0], ['x' => 10, 'y' => 10], ['x' => 0, 'y' => 10]]]],
            'sprinklers' => [[], [], []], 'zones' => [[]], 'elements' => [],
        ]])->save();
        $id = $this->id($this->postJson('/api/quotes', [...$this->draft(), 'reference' => 'Achtertuin Jansen', 'plan_id' => $plan->id, 'plan_title' => 'Achtertuin'])->assertCreated());
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);
        $token = substr($url, (int) strpos($url, '#t=') + 3);

        $this->app['auth']->forgetGuards();
        $public = $this->getJson('/api/public/quote', ['X-Offerte-Token' => $token])->assertOk()
            ->assertJsonPath('reference', 'Achtertuin Jansen')
            ->assertJsonPath('plan', ['title' => 'Achtertuin', 'lawn_m2' => 100, 'sprinklers' => 3, 'zones' => 1, 'drawing' => null]);
        $this->assertStringNotContainsString('Geheimstraat', (string) $public->getContent());
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(): array
    {
        return [
            'title' => 'Beregening achtertuin',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [
                ['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal', 'note' => 'intern'],
                ['description' => 'Aanleg', 'quantity' => '1,5', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
                ['description' => 'Regensensor', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 2000, 'vat_rate' => 21, 'section' => 'materiaal', 'optional' => true, 'selected' => false],
            ],
        ];
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function id(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
