<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Transfer\WebsiteImport;
use App\Domains\Website\Transfer\WebsiteRefused;
use App\Domains\Website\Transfer\WebsiteTables;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Taking over aquatechservice.nl, with a check of everything that was stored (Melding: TAK-0635). */
final class WebsiteImportTest extends TestCase
{
    use RefreshDatabase;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public function test_everything_comes_over_and_a_second_time_replaces_it(): void
    {
        $counts = $this->import($this->lines());

        $this->assertSame(['pages' => 2, 'page_layouts' => 1, 'services' => 1, 'service_photos' => 1], array_slice($counts, 0, 4));
        $page = DB::table('site_pages')->where('old_id', 7)->sole();
        $this->assertSame("Beregening <b>\u{201C}op maat\u{201D}</b>\nregel twee", $page->text1);
        $this->assertStringStartsWith('2026-12-29 11:22:33+00', (string) (is_string($page->created_at) ? $page->created_at : ''));
        $this->assertSame($page->id, DB::table('site_page_layouts')->value('page_id'));
        $this->assertSame(1, DB::table('site_page_layouts')->whereRaw("published->0->>'type' = 'hero'")->count());
        $this->assertSame(DB::table('site_services')->value('id'), DB::table('site_service_photos')->value('service_id'));
        $this->assertSame(base64_decode(self::PNG, true), base64_decode((string) (is_string($data = DB::table('site_files')->value('data')) ? $data : ''), true));
        $this->assertSame(5, DB::table('site_page_views')->value('views'));

        // The website changed since: one page less, another text.
        $rows = self::rows();
        array_pop($rows['pages']);
        $rows['pages'][0]['text1'] = 'Nieuw';
        $this->import($this->lines($rows));
        $this->assertSame(['Nieuw'], DB::table('site_pages')->pluck('text1')->all());
        $this->assertSame(1, DB::table('site_files')->count());
        $this->assertSame(2, DB::table('audit_log')->where('event', 'website.imported')->count());
    }

    public function test_the_texts_are_cleaned_after_the_checksum_and_keep_their_layout(): void
    {
        $rows = self::rows();
        $rows['pages'][0]['text1'] = '<h2 style="padding-left: 40px; color: rgb(0, 158, 87)" onclick="alert(1)">Kop</h2><script>alert(1)</script><p><a href="javascript:alert(1)">klik</a> <img src="/storage/images/a.png" alt="Foto" onerror="alert(1)"></p>';
        $rows['services'][0]['text2'] = '<p>Goed</p><iframe src="https://example.com"></iframe>';

        $rows['project_photos'][0]['text'] = '<b>Voor</b><form action="https://example.com"><input></form>';

        $this->import($this->lines($rows));

        $this->assertSame('<b>Voor</b>', DB::table('site_project_photos')->value('text'));
        $this->assertSame(
            '<h2 style="padding-left: 40px; color: rgb(0, 158, 87)">Kop</h2><p>klik <img src="/storage/images/a.png" alt="Foto"></p>',
            DB::table('site_pages')->where('old_id', $rows['pages'][0]['id'])->value('text1'),
        );
        $this->assertSame('<p>Goed</p>', DB::table('site_services')->value('text2'));
    }

    public function test_a_key_is_encrypted_with_the_key_of_this_hub_and_never_in_the_audit_log(): void
    {
        $this->import($this->lines());

        $stored = DB::table('site_settings')->where('name', 'ai_key')->value('value');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('sk-geheim', $stored);
        $this->assertSame('sk-geheim', Crypt::decryptString($stored));
        $this->assertSame('Nunspeet', DB::table('site_settings')->where('name', 'company_city')->value('value'));
        $this->assertStringNotContainsString('sk-geheim', (string) json_encode(DB::table('audit_log')->get()));
    }

    public function test_what_differs_from_the_website_changes_nothing(): void
    {
        $this->import($this->lines());
        $before = $this->texts();
        $lines = $this->lines();
        $last = count($lines) - 1;

        $this->assertRefused('niet compleet', array_slice($lines, 0, $last));
        $this->assertRefused('controle van pages', [$lines[0], ...array_slice($lines, 2)], drop: 'pages');
        $this->assertRefused('controle van pages', str_replace('regel twee', 'regel drie', $lines));
        $this->assertRefused('controle van files', str_replace(self::PNG, base64_encode(base64_decode(self::PNG, true).'x'), $lines));
        $this->assertRefused('beschadigd', [...$lines, $lines[1]]);
        $this->assertRefused('beschadigd', ['geen json']);
        $this->assertRefused('andere versie', ['{"format":2,"site":"aquatechservice"}']);
        $this->assertRefused('niet compleet', []);
        // The message of the database holds the whole row, so only its number is told.
        $this->assertRefused('weigert een rij van services (fout 22001)', preg_replace('/"title":"[^"]*"/', '"title":"'.str_repeat('x', 256).'"', $lines));
        $this->assertSame($before, $this->texts());
    }

    public function test_only_known_tables_and_columns_and_real_images_are_stored(): void
    {
        $head = $this->lines()[0];

        $this->assertRefused('niet kent', [$head, '{"table":"users","row":{"id":"1"}}']);
        $this->assertRefused('niet kent', [$head, '{"table":"steps","row":{"id":"1","tenant_id":"x"}}']);
        foreach (['images/a.png' => '<script>alert(1)</script>', 'images/a.html' => base64_decode(self::PNG, true), '../a.png' => base64_decode(self::PNG, true)] as $path => $content) {
            $line = json_encode(['table' => 'files', 'row' => ['path' => $path, 'sha256' => '', 'size' => '1'], 'content' => base64_encode((string) $content)], JSON_THROW_ON_ERROR);
            $this->assertRefused('geen afbeelding', [$head, $line]);
        }
        $this->assertSame(0, DB::table('site_files')->count());
    }

    public function test_every_table_of_the_website_is_replaced(): void
    {
        $tables = DB::table('information_schema.tables')->where('table_schema', DB::raw('current_schema()'))->where('table_name', 'like', 'site\_%')->where('table_name', '!=', 'site_figures')->pluck('table_name')->all();

        $this->assertEqualsCanonicalizing($tables, WebsiteTables::here());
    }

    /**
     * @param  list<string>  $lines
     * @return array<string, int>
     */
    private function import(array $lines): array
    {
        return app(WebsiteImport::class)->read($lines);
    }

    /**
     * @param  list<string>  $lines
     */
    private function assertRefused(string $reason, array $lines, ?string $drop = null): void
    {
        if ($drop !== null) {
            // The rows that point to the one that is gone go too, so only the check of the table itself can notice.
            $lines = array_values(array_filter($lines, static fn (string $line): bool => ! str_contains($line, '"table":"page_layouts"')));
        }
        try {
            $this->import($lines);
            $this->fail("Not refused: {$reason}");
        } catch (WebsiteRefused $refused) {
            $this->assertStringContainsString($reason, $refused->getMessage());
        }
    }

    /**
     * What the website would send, with the checksums as the website makes them.
     *
     * @param  array<string, list<array<string, string|null>>>|null  $tables
     * @return list<string>
     */
    private function lines(?array $tables = null): array
    {
        $tables ??= self::rows();
        $lines = ['{"format":1,"site":"aquatechservice"}'];
        $sums = [];
        foreach ([...array_keys(WebsiteTables::ROWS), 'settings', 'files'] as $table) {
            $sums[$table] = [];
            foreach ($tables[$table] ?? [] as $row) {
                $sums[$table][] = hash('sha256', self::line($row));
                $lines[] = self::line(['table' => $table, 'row' => $row, ...($table === 'files' ? ['content' => self::PNG] : [])]);
            }
        }
        $lines[] = self::line(['counts' => array_map(count(...), $sums), 'sums' => array_map(WebsiteImport::sum(...), $sums)]);

        return $lines;
    }

    /**
     * @return array<string, list<array<string, string|null>>>
     */
    private static function rows(): array
    {
        $row = static fn (string $table, array $values): array => [...array_fill_keys(WebsiteTables::ROWS[$table], null), ...$values];
        $times = ['created_at' => '2026-12-29 11:22:33', 'updated_at' => '2026-12-30 00:00:00'];
        $image = (string) base64_decode(self::PNG, true);

        /** @var array<string, list<array<string, string|null>>> $rows */
        $rows = [
            'pages' => [
                $row('pages', ['id' => '7', 'name' => 'home', 'text1' => "Beregening <b>\u{201C}op maat\u{201D}</b>\nregel twee", 'is_draft' => 'false', 'on_sitemap' => 'true', ...$times]),
                $row('pages', ['id' => '9', 'name' => 'hvtberegening_ermelo', 'text1' => '', 'is_draft' => 'true', 'deleted_at' => '2026-12-31 08:00:00', ...$times]),
            ],
            'page_layouts' => [$row('page_layouts', ['id' => '3', 'page_id' => '7', 'published' => '[{"type": "hero", "items": [], "title": "Hé"}]', 'live' => 'true', 'version' => '4', 'published_at' => '2026-12-30 10:00:00', ...$times])],
            'services' => [$row('services', ['id' => '1', 'title' => 'Aanleg', 'slug' => 'aanleg', ...$times])],
            'service_photos' => [$row('service_photos', ['id' => '2', 'service_id' => '1', 'image' => 'images/a.png', ...$times])],
            'projects' => [$row('projects', ['id' => '4', 'title' => 'Tuin', 'slug' => 'tuin', ...$times])],
            'project_photos' => [$row('project_photos', ['id' => '5', 'project_id' => '4', 'image' => 'images/a.png', ...$times])],
            'page_views' => [['day' => '2026-12-30', 'path' => '/', 'source' => 'google', 'views' => '5']],
            'clarity_days' => [['day' => '2026-12-30', 'path' => '/', 'sessions' => '3', 'scroll' => '61.37', 'seconds' => '12', 'dead_clicks' => '0', 'rage_clicks' => '0', 'quick_backs' => '1', 'errors' => '0']],
            'settings' => [['name' => 'ai_key', 'value' => 'sk-geheim', 'secret' => 'true'], ['name' => 'company_city', 'value' => 'Nunspeet', 'secret' => 'false'], ['name' => 'graph_client_secret', 'value' => '', 'secret' => 'true']],
            'files' => [['path' => 'images/a.png', 'sha256' => hash('sha256', $image), 'size' => (string) strlen($image)]],
        ];

        return $rows;
    }

    /** @param  array<string, mixed>  $value */
    private static function line(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** @return array<string, list<mixed>> */
    private function texts(): array
    {
        $texts = [];
        foreach (WebsiteTables::here() as $table) {
            $texts[$table] = array_values(DB::table($table, 't')->where('tenant_id', app(Tenancy::class)->id())->orderBy('id')->selectRaw('to_jsonb(t.*)::text as row')->pluck('row')->all());
        }

        return $texts;
    }
}
