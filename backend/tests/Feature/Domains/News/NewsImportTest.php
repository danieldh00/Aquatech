<?php

namespace Tests\Feature\Domains\News;

use App\Domains\News\NewsItem;
use App\Domains\News\NewsRead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** import:nieuws reads a fake old schema in the same transaction as the test, so nothing is left behind. */
final class NewsImportTest extends TestCase
{
    use RefreshDatabase;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string OLD_AUTHOR = '0193a1c2-7d4e-7f00-8a00-00000000f101';

    private const string OLD_READER = '0193a1c2-7d4e-7f00-8a00-00000000f102';

    private const string MESSAGE = '0193a1c2-7d4e-7f00-8a00-00000000f201';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::statement('create schema oude_app_test');
        DB::statement('create table oude_app_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz)');
        DB::statement('create table oude_app_test.users (id uuid primary key, tenant_id uuid, email text, preferences text)');
        DB::statement('create table oude_app_test.news (id uuid primary key, tenant_id uuid, title text, body text, audience text, pinned bigint, author_id uuid, author_name text, created_at timestamptz, updated_at timestamptz)');
        DB::table('oude_app_test.tenants')->insert([
            ['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z'],
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000f002', 'slug' => 'test', 'environment' => 'test', 'parent_id' => self::OLD_TENANT, 'created_at' => '2026-02-01T00:00:00Z'],
        ]);
        DB::table('oude_app_test.users')->insert([
            ['id' => self::OLD_AUTHOR, 'tenant_id' => self::OLD_TENANT, 'email' => 'Daniel@Example.com', 'preferences' => null],
            ['id' => self::OLD_READER, 'tenant_id' => self::OLD_TENANT, 'email' => 'lezer@example.com', 'preferences' => '{"newsSeenAt":"2026-12-01T10:00:00.000Z"}'],
        ]);
        DB::table('oude_app_test.news')->insert([
            $this->oldMessage(self::MESSAGE, ['title' => 'Welkom', 'pinned' => 1, 'author_id' => self::OLD_AUTHOR, 'audience' => 'iedereen']),
            $this->oldMessage('0193a1c2-7d4e-7f00-8a00-00000000f202', ['title' => str_repeat('a', 150), 'author_id' => null]),
            $this->oldMessage('0193a1c2-7d4e-7f00-8a00-00000000f203', ['tenant_id' => '0193a1c2-7d4e-7f00-8a00-00000000f002']),
        ]);
    }

    public function test_dry_run_counts_without_writing(): void
    {
        $this->import(['--droog' => true])->assertSuccessful()->expectsOutputToContain('Droogloop');

        $this->assertSame(0, NewsItem::query()->count());
    }

    public function test_imports_messages_of_the_main_organisation_and_matches_authors_and_visits_by_email(): void
    {
        $author = User::factory()->create(['email' => 'daniel@example.com']);
        $reader = User::factory()->create(['email' => 'lezer@example.com']);

        $this->import()->assertSuccessful();

        $this->assertSame(2, NewsItem::query()->count());
        $welcome = NewsItem::query()->findOrFail(self::MESSAGE);
        $this->assertSame($author->id, $welcome->author_id);
        $this->assertTrue($welcome->pinned);
        $this->assertSame('iedereen', $welcome->audience);
        $this->assertSame('2026-11-01T09:00:00+00:00', $welcome->published_at->toIso8601String());
        $long = NewsItem::query()->findOrFail('0193a1c2-7d4e-7f00-8a00-00000000f202');
        $this->assertSame(120, mb_strlen($long->title));
        $this->assertNull($long->author_id);
        $this->assertSame('Oude schrijver', $long->author_name);

        $visit = NewsRead::query()->where('user_id', $reader->id)->value('seen_at');
        $this->assertNotNull($visit);
    }

    public function test_a_second_run_updates_instead_of_duplicating_and_keeps_a_newer_visit(): void
    {
        $reader = User::factory()->create(['email' => 'lezer@example.com']);
        $this->import()->assertSuccessful();
        NewsRead::query()->where('user_id', $reader->id)->update(['seen_at' => '2026-12-10T10:00:00Z']);
        DB::table('oude_app_test.news')->where('id', self::MESSAGE)->update(['title' => 'Welkom bij AquaTech']);

        $this->import()->assertSuccessful();

        $this->assertSame(2, NewsItem::query()->count());
        $this->assertSame('Welkom bij AquaTech', NewsItem::query()->findOrFail(self::MESSAGE)->title);
        $seenAt = NewsRead::query()->where('user_id', $reader->id)->value('seen_at');
        $this->assertIsString($seenAt);
        $this->assertStringStartsWith('2026-12-10', $seenAt);
    }

    public function test_without_an_old_database_it_does_nothing(): void
    {
        config(['database.legacy_schema' => 'bestaat_niet']);

        $this->import()->assertSuccessful()->expectsOutputToContain('Geen oude database');
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function oldMessage(string $id, array $fields = []): array
    {
        return [
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'title' => 'Bericht', 'body' => 'Tekst.', 'audience' => 'medewerkers',
            'pinned' => 0, 'author_id' => null, 'author_name' => 'Oude schrijver',
            'created_at' => '2026-11-01T09:00:00Z', 'updated_at' => '2026-11-02T09:00:00Z', ...$fields,
        ];
    }

    /**
     * Runs the import command; the PendingCommand runs when it goes out of scope.
     *
     * @param  array<string, bool|string>  $options
     */
    private function import(array $options = []): PendingCommand
    {
        $command = $this->artisan('import:nieuws', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
