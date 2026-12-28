<?php

namespace Tests\Feature\Domains\Planner;

use App\Domains\Articles\Article;
use App\Domains\Planner\Drawing\DrawingContact;
use App\Domains\Planner\Drawing\DrawingSubmissions;
use App\Domains\Planner\Drawing\DrawingSubmittedMail;
use App\Domains\Planner\Http\Drawing\SubmitDrawingController;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanHistory;
use App\Domains\Quotes\Quote;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Submitting a drawing without an account (ADR 0078): module switch, honeypot, validation, ceilings, the plan for
 * review with the contact apart, the mail to the company and removal after 60 days.
 */
final class DrawingSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private const array LAWN = ['id' => 'a1', 'type' => 'lawn', 'name' => 'Gazon', 'pts' => [['x' => 0, 'y' => 0], ['x' => 10, 'y' => 0], ['x' => 10, 'y' => 5]]];

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function body(array $extra = []): array
    {
        return [
            'name' => 'Test Indiener',
            'email' => 'Indiener@Example.org',
            'phone' => '06 12345678',
            'address' => 'Teststraat 1',
            'question' => 'Graag advies.',
            'consent' => true,
            'form_ms' => 6000,
            'data' => ['meta' => ['name' => 'Mijn tuin'], 'areas' => [self::LAWN], 'serverId' => 'x', 'background' => ['dataUrl' => 'data:image/png;base64,AAAA', 'width' => 100, 'height' => 50, 'x' => 0, 'y' => 0, 'scale' => 0.3, 'opacity' => 0.6]],
            ...$extra,
        ];
    }

    private function switchOn(): void
    {
        app(Modules::class)->update(['beregening' => true, 'tekening-indienen' => true]);
    }

    public function test_module_off_shows_no_form_and_refuses(): void
    {
        $this->getJson('/api/public/drawing')->assertOk()->assertJson(['enabled' => false]);
        $this->postJson('/api/public/drawing', $this->body())->assertNotFound()->assertJson(['error' => 'not_available']);
        $this->assertSame(0, Plan::query()->count());
    }

    public function test_submits_a_drawing_for_review_with_the_contact_apart(): void
    {
        Mail::fake();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'Bedrijf', 'email' => 'info@example.org']);
        $this->switchOn();

        $this->getJson('/api/public/drawing')->assertOk()->assertJson(['enabled' => true, 'captcha' => null]);
        $this->getJson('/api/public/planner-catalog')->assertOk()->assertJson(['enabled' => true, 'ordering' => false]);

        $answer = $this->postJson('/api/public/drawing', $this->body())->assertCreated()->assertJson(['ok' => true]);
        $plan = Plan::query()->sole();
        $this->assertSame(strtoupper(substr($plan->id, 0, 8)), $answer->json('reference'));
        $this->assertNull($plan->owner_id);
        $this->assertSame('Mijn tuin', $plan->title);
        $this->assertSame(Plan::IN_REVIEW, $plan->review_status);
        $this->assertSame(DrawingSubmissions::VIA, $plan->submitted_via);
        $this->actingAs(User::factory()->admin()->create())->getJson("/api/plans/{$plan->id}")->assertOk()
            ->assertJsonPath('data.background', ['dataUrl' => 'data:image/png;base64,AAAA', 'width' => 100, 'height' => 50, 'x' => 0, 'y' => 0, 'scale' => 0.3, 'opacity' => 0.6]);
        $this->assertArrayNotHasKey('serverId', $plan->data);
        $this->assertArrayNotHasKey('background', $plan->data);

        $contact = DrawingContact::query()->sole();
        $this->assertSame('indiener@example.org', $contact->email);
        $this->assertSame($plan->id, $contact->plan_id);
        $this->assertTrue($contact->consent_at->isToday());
        $this->assertSame(['ingediend'], PlanHistory::query()->pluck('action')->all());
        Mail::assertQueued(DrawingSubmittedMail::class, fn (DrawingSubmittedMail $mail): bool => $mail->hasTo('info@example.org'));
    }

    public function test_planner_catalog_offers_ordering_only_while_the_shop_takes_orders(): void
    {
        $this->switchOn();
        app(Modules::class)->update(['webshop' => true]);
        $this->getJson('/api/public/planner-catalog')->assertOk()->assertJson(['ordering' => false]);
        app(Modules::class)->update(['webshop' => true, 'webshop-bestellen' => true]);
        $this->getJson('/api/public/planner-catalog')->assertOk()->assertJson(['ordering' => true]);
    }

    public function test_planner_catalog_for_visitors_has_only_published_articles_the_planner_knows(): void
    {
        $this->switchOn();
        foreach (['PE-25' => true, 'PE-32' => false, 'KOP-123' => true] as $code => $published) {
            $article = new Article;
            $article->forceFill(['code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => 100])->save();
            ShopArticleTerms::query()->forceCreate(['article_id' => $article->id, 'published' => $published]);
        }

        $this->getJson('/api/public/planner-catalog')->assertOk()->assertJsonPath('assortment', ['PE-25'])
            ->assertJsonPath('articles', ['PE-25' => ['code' => 'PE-25', 'name' => 'Artikel PE-25', 'price' => 1, 'vatRate' => 21, 'inStock' => false]]);
    }

    public function test_honeypot_gets_a_success_without_storing(): void
    {
        $this->switchOn();
        $this->postJson('/api/public/drawing', $this->body(['website' => 'http://spam.example']))
            ->assertCreated()->assertJson(['reference' => 'ONTVANGEN']);
        $this->assertSame(0, Plan::query()->count());
    }

    public function test_refuses_wrong_input_and_past_the_daily_ceiling(): void
    {
        $this->switchOn();
        $this->postJson('/api/public/drawing', $this->body(['email' => 'geen-adres']))->assertBadRequest();
        $this->postJson('/api/public/drawing', $this->body(['consent' => false]))->assertBadRequest();
        $this->postJson('/api/public/drawing', $this->body(['phone' => 'bel me']))->assertBadRequest();
        $this->postJson('/api/public/drawing', $this->body(['data' => ['areas' => []]]))->assertBadRequest();
        $this->postJson('/api/public/drawing', $this->body(['data' => ['areas' => [[...self::LAWN, 'id' => '<img>']]]]))->assertBadRequest();
        $this->assertSame(0, Plan::query()->count());

        for ($i = 0; $i < DrawingSubmissions::PER_DAY; $i++) {
            $this->assertTrue(app(DrawingSubmissions::class)->takeDaily());
        }
        $this->postJson('/api/public/drawing', $this->body())->assertStatus(429)->assertJson(['error' => 'rate_limited']);
    }

    public function test_refuses_a_drawing_over_two_megabytes(): void
    {
        // The test client copies a body of 2 MB a few times; phpunit.xml gives the run 2G for that (never lower it
        // here: the coverage report of the whole suite is written at the end of the same process).
        $this->switchOn();
        $huge = ['areas' => [self::LAWN], 'background' => str_repeat('A', SubmitDrawingController::MAX_CHARS + 10)];
        $this->postJson('/api/public/drawing', $this->body(['data' => $huge]))->assertStatus(413)->assertJson(['error' => 'too_large']);
        $this->assertSame(0, Plan::query()->count());
    }

    public function test_removes_unhandled_drawings_after_sixty_days_with_contact_and_timeline(): void
    {
        $this->switchOn();
        $this->postJson('/api/public/drawing', $this->body())->assertCreated();
        $plan = Plan::query()->sole();

        $this->assertSame(0, app(DrawingSubmissions::class)->pruneStale());
        $this->travel(DrawingSubmissions::RETENTION_DAYS + 1)->days();
        $this->assertSame(1, app(DrawingSubmissions::class)->pruneStale());

        $this->assertSame(0, Plan::query()->count());
        $this->assertSame(0, DrawingContact::query()->count());
        $entry = PlanHistory::query()->where('plan_id', $plan->id)->sole();
        $this->assertNull($entry->snapshot);
        $this->assertSame('Gewist plan', $entry->title);
    }

    public function test_cleanup_keeps_plans_touched_after_the_request_or_with_a_quote_past_concept(): void
    {
        // Melding: TAK-0126. Old rule (plan-store.js): review request older than 60 days, untouched since, no quote past concept.
        $this->switchOn();
        $ids = [];
        foreach (['plain', 'touched', 'quoted', 'owner', 'concept'] as $case) {
            $this->postJson('/api/public/drawing', $this->body(['name' => "Indiener {$case}"]))->assertCreated();
            $ids[$case] = Plan::query()->where('customer_name', "Indiener {$case}")->sole()->id;
        }
        $this->travel(1)->days();
        Plan::query()->whereKey($ids['touched'])->update(['updated_at' => now()]);
        $owner = User::factory()->create();
        Plan::query()->whereKey($ids['owner'])->update(['owner_id' => $owner->id, 'updated_at' => Plan::query()->whereKey($ids['owner'])->value('review_requested_at')]);
        $this->quote(['plan_id' => $ids['quoted'], 'status' => 'verzonden']);
        $this->quote(['owner_id' => $owner->id, 'status' => 'akkoord']);
        $this->quote(['plan_id' => $ids['concept'], 'status' => 'concept']);

        $this->travel(DrawingSubmissions::RETENTION_DAYS + 1)->days();
        $this->assertSame(2, app(DrawingSubmissions::class)->pruneStale());

        $left = Plan::query()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ids['touched'], $ids['quoted'], $ids['owner']], $left);
    }

    /** @param  array<string, mixed>  $fields */
    private function quote(array $fields): void
    {
        $number = Quote::query()->count() + 1;
        $quote = new Quote;
        $quote->forceFill([
            'number' => 'T2026-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
            'customer' => ['name' => 'Klant'],
            'quote_date' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
            'vat_breakdown' => [],
            ...$fields,
        ])->save();
    }
}
