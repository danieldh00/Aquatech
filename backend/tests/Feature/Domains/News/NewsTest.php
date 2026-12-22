<?php

namespace Tests\Feature\Domains\News;

use App\Domains\Audit\AuditEntry;
use App\Domains\News\NewsItem;
use App\Domains\News\NewsMail;
use App\Domains\Team\Http\RejectCustomerAccount;
use App\Domains\Team\Http\RequireRight;
use App\Domains\Team\Role;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class NewsTest extends TestCase
{
    use RefreshDatabase;

    private const array MESSAGE = ['title' => 'Nieuwe bus', 'body' => 'Vanaf maandag rijden we met de nieuwe bus.', 'audience' => 'medewerkers'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_guest_gets_401_on_every_route(): void
    {
        $id = $this->message()->id;

        $this->getJson('/api/news')->assertUnauthorized();
        $this->postJson('/api/news/seen')->assertUnauthorized();
        $this->postJson('/api/news', self::MESSAGE)->assertUnauthorized();
        $this->putJson("/api/news/{$id}", self::MESSAGE)->assertUnauthorized();
        $this->deleteJson("/api/news/{$id}")->assertUnauthorized();
    }

    public function test_user_without_nieuws_gets_403_on_writing_also_for_an_unknown_id(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $unknown = (string) Str::uuid7();

        $this->postJson('/api/news', self::MESSAGE)->assertForbidden();
        $this->putJson("/api/news/{$unknown}", self::MESSAGE)->assertForbidden();
        $this->deleteJson("/api/news/{$unknown}")->assertForbidden();
        $this->assertSame(0, NewsItem::query()->count());
    }

    public function test_unknown_id_and_a_message_of_another_organisation_give_404(): void
    {
        $this->actingAs($this->writer());
        $foreign = $this->message();
        DB::table('news')->where('id', $foreign->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $unknown = (string) Str::uuid7();

        $this->putJson("/api/news/{$unknown}", self::MESSAGE)->assertNotFound();
        $this->deleteJson("/api/news/{$unknown}")->assertNotFound();
        $this->putJson("/api/news/{$foreign->id}", self::MESSAGE)->assertNotFound();
        $this->deleteJson("/api/news/{$foreign->id}")->assertNotFound();
        $this->getJson('/api/news')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame(1, DB::table('news')->count());
    }

    public function test_store_rejects_wrong_input_with_422(): void
    {
        $this->actingAs($this->writer());

        $this->postJson('/api/news', [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'body', 'audience']);
        $this->postJson('/api/news', [...self::MESSAGE, 'title' => "  \n "])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->postJson('/api/news', [...self::MESSAGE, 'title' => str_repeat('a', 121)])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->postJson('/api/news', [...self::MESSAGE, 'body' => str_repeat('a', 4001)])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson('/api/news', [...self::MESSAGE, 'audience' => 'klanten'])->assertUnprocessable()->assertJsonValidationErrors('audience');
        $this->postJson('/api/news', [...self::MESSAGE, 'pinned' => 'ja'])->assertUnprocessable()->assertJsonValidationErrors('pinned');
        $this->postJson('/api/news', [...self::MESSAGE, 'title' => ['x']])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->assertSame(0, NewsItem::query()->count());
    }

    public function test_store_places_a_cleaned_message_and_writes_the_audit_log(): void
    {
        $writer = $this->writer();

        $response = $this->actingAs($writer)->postJson('/api/news', [
            'title' => "  Nieuwe\n  bus ",
            'body' => "Regel een\r\nregel twee\n\n\n\nAlinea\u{0007} twee ",
            'audience' => 'iedereen',
            'pinned' => true,
        ])->assertCreated();

        $response->assertJsonPath('data.title', 'Nieuwe bus')
            ->assertJsonPath('data.body', "Regel een\nregel twee\n\nAlinea twee")
            ->assertJsonPath('data.audience', 'iedereen')
            ->assertJsonPath('data.pinned', true)
            ->assertJsonPath('data.author_name', $writer->name)
            ->assertJsonPath('data.is_new', false)
            ->assertJsonPath('mailed', null);
        $this->assertSame(
            ['id', 'title', 'body', 'audience', 'pinned', 'author_name', 'published_at', 'updated_at', 'is_new'],
            array_keys($this->arrayAt($response, 'data')),
        );
        $this->assertTrue(AuditEntry::query()->where('event', 'news.created')->where('user_id', $writer->id)
            ->where('context->audience', 'iedereen')->exists());
        Mail::assertNothingQueued();
    }

    public function test_store_with_mail_queues_one_mail_per_active_colleague_never_to_customers(): void
    {
        $writer = $this->writer();
        $colleague = User::factory()->withRole('installateur')->create();
        User::factory()->withRole('picker')->disabled()->create();
        User::factory()->withRole('klant')->create();

        $this->actingAs($writer)->postJson('/api/news', [...self::MESSAGE, 'mail' => true])
            ->assertCreated()
            ->assertJsonPath('mailed', 1);

        Mail::assertQueued(NewsMail::class, 1);
        Mail::assertQueued(NewsMail::class, fn (NewsMail $mail): bool => $mail->hasTo($colleague->email)
            && $mail->hasReplyTo($writer->email) && $mail->title === 'Nieuwe bus');
        $this->assertTrue(AuditEntry::query()->where('event', 'news.created')->where('context->mailed', 1)->exists());
    }

    public function test_update_changes_the_message_but_keeps_the_publication_moment(): void
    {
        $writer = $this->writer();
        $item = $this->message(['published_at' => now()->subDay()]);

        $this->actingAs($writer)->putJson("/api/news/{$item->id}", [...self::MESSAGE, 'title' => 'Andere titel', 'audience' => 'iedereen', 'mail' => true])
            ->assertOk()
            ->assertJsonPath('data.title', 'Andere titel')
            ->assertJsonPath('data.audience', 'iedereen')
            ->assertJsonPath('data.pinned', false)
            ->assertJsonPath('data.published_at', $item->published_at->toIso8601ZuluString());

        Mail::assertNothingQueued();
        $this->assertTrue(AuditEntry::query()->where('event', 'news.updated')->where('context->news', $item->id)->exists());
        $this->putJson("/api/news/{$item->id}", ['title' => 'Zonder tekst'])->assertUnprocessable()->assertJsonValidationErrors(['body', 'audience']);
    }

    public function test_delete_removes_the_message(): void
    {
        $writer = $this->writer();
        $item = $this->message();

        $this->actingAs($writer)->deleteJson("/api/news/{$item->id}")->assertNoContent();

        $this->assertSame(0, NewsItem::query()->count());
        $this->assertTrue(AuditEntry::query()->where('event', 'news.deleted')->where('context->news', $item->id)->exists());
    }

    public function test_list_puts_pinned_first_and_customers_only_see_messages_for_everyone(): void
    {
        // The customer part of this code is dormant since TAK-0170 (customers never use the app API); it keeps its test.
        $this->withoutMiddleware([RejectCustomerAccount::class, RequireRight::class]);
        $this->message(['title' => 'Oud', 'published_at' => now()->subDays(3)]);
        $this->message(['title' => 'Vast', 'pinned' => true, 'published_at' => now()->subDays(5)]);
        $this->message(['title' => 'Voor iedereen', 'audience' => 'iedereen', 'published_at' => now()->subDay()]);

        $this->actingAs(User::factory()->withRole('installateur')->create())->getJson('/api/news')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.*.title', ['Vast', 'Voor iedereen', 'Oud'])
            ->assertJsonPath('can_post', false);

        $this->actingAs(User::factory()->withRole('klant')->create())->getJson('/api/news')
            ->assertOk()
            ->assertJsonPath('data.*.title', ['Voor iedereen']);

        $this->actingAs($this->writer())->getJson('/api/news')->assertJsonPath('can_post', true);
    }

    public function test_new_since_the_last_visit_and_marking_as_seen(): void
    {
        // The customer part of this code is dormant since TAK-0170 (customers never use the app API); it keeps its test.
        $this->withoutMiddleware([RejectCustomerAccount::class, RequireRight::class]);
        $reader = User::factory()->withRole('installateur')->create(['created_at' => now()->subWeek()]);
        $this->message(['title' => 'Voor het account', 'published_at' => now()->subWeeks(2)]);
        $this->message(['title' => 'Na het account', 'published_at' => now()->subDays(2)]);
        $this->message(['title' => 'Eigen bericht', 'author_id' => $reader->id, 'published_at' => now()->subDay()]);
        $this->message(['title' => 'Ook voor klanten', 'audience' => 'iedereen', 'published_at' => now()->subHour()]);

        $response = $this->actingAs($reader)->getJson('/api/news')->assertOk()->assertJsonPath('unread', 2);
        $this->assertSame(['Ook voor klanten', 'Na het account'], $this->newTitles($response));

        $this->postJson('/api/news/seen')->assertOk()->assertJsonPath('unread', 0);
        $this->postJson('/api/news/seen')->assertOk();
        $this->assertSame(1, DB::table('news_reads')->where('user_id', $reader->id)->count());
        $this->getJson('/api/news')->assertJsonPath('unread', 0)->assertJsonPath('data.0.is_new', false);

        $this->message(['title' => 'Later', 'published_at' => now()->addMinute()]);
        $this->getJson('/api/news')->assertJsonPath('unread', 1);

        $customer = User::factory()->withRole('klant')->create(['created_at' => now()->subWeek()]);
        $this->actingAs($customer)->getJson('/api/news')->assertJsonPath('unread', 1);
    }

    public function test_list_does_not_query_per_message(): void
    {
        $reader = User::factory()->withRole('installateur')->create();
        for ($i = 0; $i < 5; $i++) {
            $this->message(['title' => "Bericht {$i}"]);
        }
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->actingAs($reader)->getJson('/api/news')->assertOk()->assertJsonCount(5, 'data');

        // Role, last visit, list, the version log, unread messages and unread versions.
        $this->assertSame(6, $queries);
    }

    /** A staff member with an own role that has the right `nieuws` (no `beheer`, so no 2FA needed). */
    private function writer(): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'redactie', 'name' => 'Redactie', 'kind' => 'medewerker', 'rights' => ['nieuws.volledig']])->save();

        return User::factory()->withRole('redactie')->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function message(array $attributes = []): NewsItem
    {
        $item = new NewsItem;
        $item->forceFill([
            'title' => 'Bericht', 'body' => 'Tekst.', 'audience' => 'medewerkers', 'pinned' => false,
            'author_id' => null, 'author_name' => 'Iemand', 'published_at' => now()->subHours(2), ...$attributes,
        ])->save();

        return $item;
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<array-key, mixed>
     */
    private function arrayAt(TestResponse $response, string $path): array
    {
        $value = $response->json($path);
        $this->assertIsArray($value);

        return $value;
    }

    /**
     * The titles marked as new, in list order.
     *
     * @param  TestResponse<Response>  $response
     * @return list<string>
     */
    private function newTitles(TestResponse $response): array
    {
        $new = [];
        foreach ($this->arrayAt($response, 'data') as $row) {
            if (is_array($row) && ($row['is_new'] ?? false) === true && is_string($row['title'] ?? null)) {
                $new[] = $row['title'];
            }
        }

        return $new;
    }
}
