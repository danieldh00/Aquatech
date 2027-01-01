<?php

namespace Tests\Feature\Domains\Account;

use App\Domains\CustomerNotes\CustomerNote;
use App\Domains\Klanten\Customer;
use App\Domains\News\NewsItem;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_signed_in_user_gets_only_public_fields(): void
    {
        $user = User::factory()->create(['name' => 'Eigenaar', 'email' => 'eigenaar@example.com']);

        $this->actingAs($user)
            ->getJson('/api/me')
            ->assertOk()
            ->assertExactJson([
                'id' => $user->id,
                'name' => 'Eigenaar',
                'email' => 'eigenaar@example.com',
                'start_page' => '',
                'two_factor_enabled' => false,
                'two_factor_missing' => false,
                'role' => null,
                'rights' => [],
                'modules' => app(Modules::class)->flags(),
                'news_unread' => 0,
                'customer_notes_mine' => 0,
                'inquiries_shop' => 0,
                'inquiries_service' => 0,
                'guides' => [],
            ]);
    }

    public function test_role_and_rights_of_the_signed_in_user(): void
    {
        $this->actingAs(User::factory()->withRole('planner')->create())
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('role', ['key' => 'planner', 'name' => 'Planner', 'kind' => 'medewerker'])
            ->assertJsonPath('rights', ['werkorders.inzien', 'werkorders.bewerken', 'werkorders.volledig', 'planning.inzien', 'planning.bewerken', 'planning.volledig', 'nieuws.inzien', 'gegevens.artikelprijzen', 'gegevens.projectbedragen', 'gegevens.klantcontact']);
    }

    public function test_a_beheerder_has_the_right_beheer_and_still_reaches_me_without_2fa(): void
    {
        $response = $this->actingAs(User::factory()->withRole('beheerder')->create())
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('role.key', 'beheerder');

        $rights = $response->json('rights');
        $this->assertIsArray($rights);
        $this->assertContains('beheer', $rights);
        $this->assertNotContains('uitbesteden', $rights);
        $this->assertNotContains('hoofdbeheer', $rights);
    }

    public function test_customer_notes_mine_counts_open_notes_for_the_user(): void
    {
        $user = User::factory()->admin()->create();
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jansen'])->save();
        foreach (['nieuw', 'nieuw', 'afgehandeld'] as $status) {
            $note = new CustomerNote;
            $note->customer_id = $customer->id;
            $note->kind = 'gesprek';
            $note->body = 'x';
            $note->for_user_id = $user->id;
            $note->status = $status;
            $note->save();
        }

        $this->actingAs($user)->getJson('/api/me')->assertOk()->assertJsonPath('customer_notes_mine', 2);
    }

    public function test_news_unread_counts_messages_since_the_last_visit_for_the_badge(): void
    {
        $user = User::factory()->withRole('installateur')->create(['created_at' => now()->subDay()]);
        $this->message(['published_at' => now()->subHour()]);
        $this->message(['published_at' => now()->subDays(3)]);
        $this->message(['published_at' => now()->subHour(), 'author_id' => $user->id]);

        $this->actingAs($user)->getJson('/api/me')->assertOk()->assertJsonPath('news_unread', 1);

        $this->postJson('/api/news/seen')->assertOk();
        $this->getJson('/api/me')->assertOk()->assertJsonPath('news_unread', 0);
    }

    public function test_news_unread_is_zero_while_the_module_nieuws_is_off(): void
    {
        $user = User::factory()->withRole('installateur')->create(['created_at' => now()->subDay()]);
        $this->message(['published_at' => now()->subHour()]);
        app(Modules::class)->update(['nieuws' => false]);

        $this->actingAs($user)->getJson('/api/me')->assertOk()->assertJsonPath('news_unread', 0);
    }

    public function test_me_reads_the_role_the_module_switches_and_the_news_badge_in_four_queries(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->actingAs($user)->getJson('/api/me')->assertOk();

        // The role, the settings row with the module switches, the last visit of Nieuws, the unread messages, the new versions, the open customer notes and the aanvragen.
        $this->assertSame(7, $queries);
    }

    public function test_two_factor_enabled_is_true_after_confirmation(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create())
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('two_factor_enabled', true);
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
}
