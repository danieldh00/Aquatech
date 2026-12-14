<?php

namespace Tests\Feature\Domains\News;

use App\Domains\News\LastSeen;
use App\Domains\News\NewsRead;
use App\Domains\News\ReleaseNote;
use App\Domains\News\ReleaseNotes;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The version log on the page Nieuws: rights per item, order, "new" counting and the seen version. */
final class ReleaseNotesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->note('1.9.0', '2026-12-01', 'Oud', [['text' => 'Voor iedereen.']]);
        $this->note('1.10.0', '2026-12-10', 'Nieuwer', [['text' => 'Voor beheer.', 'for' => ['beheer']], ['text' => 'Ook voor iedereen.']]);
        $this->note('1.10.1', '2026-12-12', 'Alleen beheer', [['text' => 'Intern.', 'for' => ['beheer']]]);
        $this->note('1.10.2', '2026-12-13', 'Leeg', []);
    }

    public function test_orders_by_version_number_not_by_text(): void
    {
        $this->assertSame(100_100_000, ReleaseNotes::ordering('1.10.0'));
        $this->assertGreaterThan(ReleaseNotes::ordering('1.9.0'), ReleaseNotes::ordering('1.10.0'));
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/news')->assertUnauthorized();
    }

    public function test_an_admin_sees_every_item_newest_first_and_versions_without_visible_items_drop_out(): void
    {
        $admin = User::factory()->withRole('admin')->create();

        $response = $this->actingAs($admin)->getJson('/api/news')->assertOk();

        $this->assertSame(['1.10.1', '1.10.0', '1.9.0'], $this->versions($response->json('releases')));
        $response->assertJsonPath('releases.1.items.0.text', 'Voor beheer.')
            ->assertJsonPath('releases.1.date', '2026-12-10')
            ->assertJsonPath('releases.1.title', 'Nieuwer')
            ->assertJsonMissingPath('releases.1.items.0.for');
    }

    public function test_an_item_with_rights_is_hidden_from_a_user_without_them(): void
    {
        $user = User::factory()->withRole('installateur')->create();

        $response = $this->actingAs($user)->getJson('/api/news')->assertOk();

        $this->assertSame(['1.10.0', '1.9.0'], $this->versions($response->json('releases')));
        $this->assertSame([['text' => 'Ook voor iedereen.']], $response->json('releases.0.items'));
        $this->assertStringNotContainsString('Intern.', (string) $response->getContent());
    }

    public function test_new_versions_count_in_the_badge_until_the_page_is_opened_then_the_newest_version_is_remembered(): void
    {
        $user = User::factory()->withRole('installateur')->create(['created_at' => '2026-12-05 10:00:00']);
        NewsRead::query()->create(['user_id' => $user->id, 'seen_at' => '2026-12-06 10:00:00', 'seen_release' => '1.9.0']);

        $this->actingAs($user)->getJson('/api/me')->assertOk()->assertJsonPath('news_unread', 1);
        $this->getJson('/api/news')->assertOk()->assertJsonPath('seen_release', '1.9.0')->assertJsonPath('unread', 1);

        $this->postJson('/api/news/seen')->assertOk();

        $this->getJson('/api/news')->assertOk()->assertJsonPath('seen_release', '1.10.2')->assertJsonPath('unread', 0);
    }

    public function test_without_a_seen_version_only_a_version_from_the_day_of_the_account_counts(): void
    {
        $old = User::factory()->withRole('installateur')->create(['created_at' => '2026-12-12 08:00:00']);
        $new = User::factory()->withRole('installateur')->create(['created_at' => '2026-12-10 08:00:00']);

        $this->assertSame(0, $this->unread($old));
        $this->assertSame(1, $this->unread($new));
    }

    public function test_the_profile_shows_the_newest_version_with_the_build_for_a_new_stack_build(): void
    {
        $releases = app(ReleaseNotes::class);

        $this->assertSame('1.10.2 (build 1a2b3c4)', $releases->displayVersion('0.0.0-1a2b3c4d5e6f'));
        $this->assertSame('1.10.2', $releases->displayVersion('0.0.0'));
        $this->assertSame('2.0.0', $releases->displayVersion('2.0.0'));
    }

    /**
     * @return list<string>
     */
    private function versions(mixed $releases): array
    {
        $this->assertIsArray($releases);

        return array_values(array_map(static fn (mixed $release): string => is_array($release) && is_string($release['version'] ?? null) ? $release['version'] : '', $releases));
    }

    private function unread(User $user): int
    {
        return app(LastSeen::class)->unreadCount($user, app(LastSeen::class)->of($user));
    }

    /**
     * @param  list<array{text: string, for?: list<string>}>  $items
     */
    private function note(string $version, string $date, string $title, array $items): void
    {
        ReleaseNote::query()->forceCreate([
            'version' => $version, 'ordering' => ReleaseNotes::ordering($version), 'released_on' => $date, 'title' => $title, 'items' => $items,
        ]);
    }
}
