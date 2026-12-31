<?php

namespace Tests\Feature\Domains\StartData;

use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Domains\StartData\StartDataExport;
use App\Domains\StartData\StartDataImport;
use App\Domains\StartData\StartDataRefused;
use App\Domains\StartData\StartDataTables;
use App\Domains\TestData\TestDataSet;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/** Filling a new production Hub from the test stand, once (Melding: TAK-0625). */
final class StartDataTest extends TestCase
{
    use RefreshDatabase;
    use WebshopOn;

    public function test_articles_prices_and_choices_come_along_and_customers_orders_and_keys_do_not(): void
    {
        app(TestDataSet::class)->fill();
        $user = User::factory()->create();
        $article = $this->text(DB::table('articles')->value('id'));
        $this->insert('article_images', ['article_id' => $article, 'name' => 'a.webp', 'mime' => 'image/webp', 'width' => 1, 'height' => 1, 'size_bytes' => 4, 'content_hash' => 'h', 'data' => Crypt::encryptString("\x00\xff\x01x"), 'thumb' => Crypt::encryptString('thumb')]);
        $parent = $this->insert('article_packagings', ['article_id' => $article, 'code' => 'P1', 'name' => 'Doos', 'factor' => 10, 'audience' => 'iedereen']);
        $this->insert('article_packagings', ['article_id' => $article, 'code' => 'P2', 'name' => 'Pallet', 'factor' => 100, 'audience' => 'iedereen', 'parent_id' => $parent, 'parent_qty' => 10]);
        $this->insert('article_aliases', ['article_id' => $article, 'alias' => 'oud-1', 'kind' => 'ean', 'created_by' => $user->id]);
        $this->insert('roles', ['key' => 'buitendienst', 'name' => 'Buitendienst', 'description' => '', 'kind' => 'medewerker', 'rights' => '{"klanten": "inzien"}']);
        DB::table('stock_levels')->where('article_id', $article)->delete();
        $this->insert('stock_levels', ['article_id' => $article, 'on_hand' => 12, 'min_qty' => 3, 'location' => 'A1']);
        $settings = app(Settings::class);
        $settings->set('quoteProfile', ['name' => 'Testbedrijf', 'leeg' => (object) []]);
        $settings->set('mollieApiKey', 'test_'.str_repeat('a', 30));
        $settings->set('mailLayout', ['iets' => Crypt::encryptString('geheim')]);
        $this->assertTrue(app(Modules::class)->isOn('webshop'));

        $before = $this->snapshot();
        $lines = $this->export();
        $this->emptyHub();
        $this->otherKey();
        $counts = app(StartDataImport::class)->read($lines);

        $this->assertSame($before, $this->snapshot());
        $this->assertGreaterThan(5, $counts['articles']);
        foreach (['customers', 'web_orders', 'quotes', 'stock_movements'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $image = DB::table('article_images')->where('name', 'a.webp')->sole();
        $this->assertSame("\x00\xff\x01x", Crypt::decryptString($this->text($image->data)));
        $this->assertSame('thumb', Crypt::decryptString($this->text($image->thumb)));
        $this->assertNull($image->medium);
        $this->assertSame($parent, DB::table('article_packagings')->where('code', 'P2')->value('parent_id'));
        $this->assertNull(DB::table('article_aliases')->where('alias', 'oud-1')->sole()->created_by);
        $level = DB::table('stock_levels')->where('article_id', $article)->sole();
        $this->assertEquals([0, 3, 'A1'], [$level->on_hand, $level->min_qty, $level->location]);
        $this->assertSame('{"klanten": "inzien"}', DB::table('roles')->where('key', 'buitendienst')->value('rights'));
        $this->assertSame('{"leeg": {}, "name": "Testbedrijf"}', DB::table('settings')->where('key', 'quoteProfile')->value('value'));
        $this->assertFalse(DB::table('settings')->whereIn('key', ['mollieApiKey', 'mailLayout'])->exists());
        app()->forgetInstance(Settings::class);
        $this->assertFalse(app()->make(Modules::class)->isOn('webshop'));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'start_data.imported')->count());
    }

    public function test_what_a_new_hub_made_itself_goes_also_when_the_other_hub_has_none(): void
    {
        app(TestDataSet::class)->fill();
        DB::table('item_units')->delete();
        $lines = $this->export();
        $this->emptyHub();
        $this->insert('item_units', ['name' => 'emmer']);

        app(StartDataImport::class)->read($lines);
        $this->assertSame(0, DB::table('item_units')->count());
    }

    public function test_a_hub_in_use_is_never_overwritten(): void
    {
        app(TestDataSet::class)->fill();
        $lines = $this->export();
        $before = $this->snapshot();

        $this->assertRefused('al in gebruik', $lines);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_incomplete_foreign_or_older_data_changes_nothing(): void
    {
        $this->insert('item_units', ['name' => 'proefeenheid']);
        $lines = $this->export();
        $before = $this->snapshot();
        $head = $lines[0];
        $unknown = [$head, '{"table":"users","row":{"id":"x"}}'];
        $setting = [$head, '{"table":"settings","row":{"key":"mollieApiKey","value":"x"}}'];

        $this->assertRefused('niet compleet', array_slice($lines, 0, -1));
        $this->assertRefused('niet compleet', [$head, ...array_slice($lines, 2)]);
        $this->assertRefused('iets onbekends', $unknown);
        $this->assertRefused('niet meegaat', $setting);
        $this->assertRefused('niet dezelfde versie', ['{"format":1,"migration":"0001_oud"}']);
        $this->assertRefused('geen startgegevens', ['{"format":9}']);
        $this->assertRefused('niet compleet', []);
        $this->assertSame($before, $this->snapshot());
    }

    /**
     * @return list<string>
     */
    private function export(): array
    {
        $lines = [];
        app(StartDataExport::class)->write(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        return $lines;
    }

    /**
     * @param  list<string>  $lines
     */
    private function assertRefused(string $reason, array $lines): void
    {
        try {
            app(StartDataImport::class)->read($lines);
            $this->fail("Not refused: {$reason}");
        } catch (StartDataRefused $refused) {
            $this->assertStringContainsString($reason, $refused->getMessage());
        }
    }

    /** Every copied row as text, without what is meant to differ. */
    private function snapshot(): string
    {
        $all = [];
        foreach (StartDataTables::COPY as $table => $rules) {
            $skip = [...($rules['clear'] ?? []), ...($rules['sealed'] ?? []), ...array_keys($rules['set'] ?? [])];
            $all[$table] = DB::table($table)->orderBy('id')->selectRaw("(to_jsonb({$table}.*) - ?::text[])::text as row", ['{'.implode(',', $skip).'}'])->pluck('row')->all();
        }

        return json_encode($all, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    }

    /** What a new stack has: the tables, the organisation and the fixed roles. */
    private function emptyHub(): void
    {
        $tables = array_filter([...array_keys(StartDataTables::COPY), ...StartDataTables::LEAVE, 'settings'], static fn (string $table): bool => $table !== 'audit_log');
        DB::statement('truncate '.implode(', ', $tables).' cascade');
        DB::table('roles')->where('key', 'buitendienst')->delete();
    }

    private function otherKey(): void
    {
        $cipher = config()->string('app.cipher');
        Crypt::swap(new Encrypter(Encrypter::generateKey($cipher), $cipher));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function insert(string $table, array $values): string
    {
        $id = Str::uuid7()->toString();
        DB::table($table)->insert([...$values, 'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function text(mixed $value): string
    {
        $this->assertIsString($value);

        return $value;
    }
}
