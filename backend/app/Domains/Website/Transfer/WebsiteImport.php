<?php

namespace App\Domains\Website\Transfer;

use App\Domains\Audit\AuditLog;
use App\Domains\Website\Builder\BuilderRefused;
use App\Domains\Website\Builder\Html;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Pages\PageCache;
use App\Support\Tenancy\Tenancy;
use finfo;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;
use stdClass;

/**
 * Takes over what `website:exporteren` of the website writes, all or nothing, and can be run again: it replaces everything of the
 * website here. Afterwards every row is read back from the database in the form the website sent it, and the checksum per table must be
 * the one of the website. So a text that is cut off, an image that changed or a key that cannot be opened stops it. Then the texts are
 * cleaned as on a save in the admin here.
 */
final class WebsiteImport
{
    public const int FORMAT = 1;

    private const int ROWS_PER_INSERT = 200;

    /** @var array<string, string> What a browser may get as an image of the website; no SVG, which can hold scripts. */
    private const array IMAGES = ['image/jpeg' => 'jpe?g', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    /** In site_settings: the content was changed in this Hub, so taking over the old website again would throw that away. */
    public const string LOCK = 'managed_in_hub';

    /** @var array<string, array<string, string>> Table of the website => its number of a row => the id here */
    private array $ids = [];

    public function __construct(private readonly Tenancy $tenancy, private readonly AuditLog $audit) {}

    /** Whether the website is in this Hub. */
    public static function isDone(): bool
    {
        return Page::query()->exists();
    }

    /** What somebody adds before that would lock the take-over, so it is refused. */
    public static function mustBeDone(): void
    {
        if (! self::isDone()) {
            throw new HttpResponseException(new JsonResponse(['code' => 'no_website', 'message' => 'De website is nog niet overgenomen in deze Hub.'], 409));
        }
    }

    /** Called with every change of the content in this Hub. */
    public static function lock(): void
    {
        DB::table('site_settings')->insertOrIgnore([
            'id' => Str::uuid7()->toString(), 'tenant_id' => app(Tenancy::class)->id(), 'name' => self::LOCK, 'value' => '1', 'secret' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param  iterable<string>  $lines
     * @param  bool  $overwrite  Also when content was changed in this Hub: that is lost then
     * @return array<string, int> the number of rows per table of the website
     *
     * @throws WebsiteRefused
     */
    public function read(iterable $lines, bool $overwrite = false): array
    {
        $this->ids = [];

        return DB::transaction(function () use ($lines, $overwrite): array {
            DB::statement('select pg_advisory_xact_lock(hashtext(?))', ['website:'.$this->tenancy->id()]);
            if (! $overwrite && DB::table('site_settings')->where('tenant_id', $this->tenancy->id())->where('name', self::LOCK)->exists()) {
                throw new WebsiteRefused('De website is al aangepast in deze Hub. Opnieuw overnemen gooit die wijzigingen weg; gebruik daarvoor --overschrijven. Er is niets overgenomen.');
            }
            $tail = $this->store($lines);
            $counts = [];
            foreach ([...array_keys(WebsiteTables::ROWS), 'settings', 'files'] as $table) {
                $rows = $this->stored($table);
                $counts[$table] = count($rows);
                if (($tail['counts'][$table] ?? null) !== $counts[$table] || ($tail['sums'][$table] ?? null) !== self::sum($rows)) {
                    throw new WebsiteRefused("De controle van {$table} klopt niet: wat hier staat is niet gelijk aan de website. Er is niets overgenomen.");
                }
            }
            $this->cleanTexts();
            PageCache::clear();
            $this->audit->record('website.imported', null, $counts);

            return $counts;
        });
    }

    /**
     * Leaves in the taken over texts only what the editor here may save. After the comparison, because the checksum is of the text as
     * the website sent it. The blocks of the page builder are cleaned each time they are shown.
     */
    private function cleanTexts(): void
    {
        foreach (['site_pages', 'site_services', 'site_projects'] as $table) {
            foreach (DB::table($table)->where('tenant_id', $this->tenancy->id())->get(['id', ...WebsiteTables::TEXTS]) as $row) {
                $changed = [];
                foreach (self::texts($row) as $column => $value) {
                    if ($column === 'id' || $value === null) {
                        continue;
                    }
                    try {
                        $clean = Html::clean($value);
                    } catch (BuilderRefused) {
                        throw new WebsiteRefused("Een tekst in {$table} is te groot om te controleren. Er is niets overgenomen.");
                    }
                    if ($clean !== $value) {
                        $changed[$column] = $clean;
                    }
                }
                if ($changed !== []) {
                    DB::table($table)->where('tenant_id', $this->tenancy->id())->where('id', $row->id)->update($changed);
                }
            }
        }
    }

    /**
     * The checksum of a table, whatever the order of its rows; TransferExport::sum() of the website is the same.
     *
     * @param  list<string>  $rows
     */
    public static function sum(array $rows): string
    {
        sort($rows, SORT_STRING);

        return hash('sha256', implode("\n", $rows));
    }

    /**
     * @param  iterable<string>  $lines
     * @return array{counts: array<array-key, mixed>, sums: array<array-key, mixed>}
     */
    private function store(iterable $lines): array
    {
        $started = false;
        $tail = null;
        /** @var list<array<string, mixed>> $waiting */
        $waiting = [];
        $current = '';
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $entry = self::decode($line);
            if ($tail !== null) {
                throw self::damaged();
            }
            if (! $started) {
                if (($entry->format ?? null) !== self::FORMAT || ($entry->site ?? null) !== 'aquatechservice') {
                    throw new WebsiteRefused('Dit zijn geen gegevens van de website, of de website heeft een andere versie. Er is niets overgenomen.');
                }
                $started = true;
                foreach (WebsiteTables::here() as $table) {
                    DB::table($table)->where('tenant_id', $this->tenancy->id())->delete();
                }

                continue;
            }
            if (isset($entry->counts, $entry->sums)) {
                $tail = ['counts' => (array) $entry->counts, 'sums' => (array) $entry->sums];

                continue;
            }
            $table = $entry->table ?? null;
            $row = $entry->row ?? null;
            if (! is_string($table) || ! $row instanceof stdClass) {
                throw self::damaged();
            }
            $values = $this->values($table, self::texts($row), $entry->content ?? null);
            if ($table !== $current || count($waiting) >= self::ROWS_PER_INSERT || $table === 'files') {
                $this->insert($current, $waiting);
                $waiting = [];
                $current = $table;
            }
            $waiting[] = $values;
        }
        $this->insert($current, $waiting);
        // The tail is missing when the other side stopped halfway.
        if ($tail === null) {
            throw new WebsiteRefused('De gegevens van de website zijn niet compleet. Er is niets overgenomen.');
        }

        return $tail;
    }

    /**
     * The row as it is stored here.
     *
     * @param  array<string, string|null>  $row
     * @return array<string, mixed>
     */
    private function values(string $table, array $row, mixed $content): array
    {
        $expected = match ($table) {
            'settings' => WebsiteTables::SETTING,
            'files' => WebsiteTables::FILE,
            default => WebsiteTables::ROWS[$table] ?? throw self::unknown(),
        };
        if (array_keys($row) !== $expected) {
            throw self::unknown();
        }
        $id = Str::uuid7()->toString();
        $values = ['id' => $id];
        if ($table === 'settings') {
            $secret = $row['secret'] === 'true' && $row['value'] !== '';

            return [...$values, 'name' => $row['name'], 'value' => $secret ? Crypt::encryptString((string) $row['value']) : $row['value'], 'secret' => $row['secret'], 'created_at' => now(), 'updated_at' => now()];
        }
        if ($table === 'files') {
            return [...$values, ...self::file((string) $row['path'], $content), 'created_at' => now(), 'updated_at' => now()];
        }
        foreach ($row as $column => $value) {
            if ($column === 'id') {
                $this->ids[$table][(string) $value] = $id;
                $values['old_id'] = $value;
            } elseif (isset(WebsiteTables::PARENTS[$column])) {
                $values[$column] = $this->ids[WebsiteTables::PARENTS[$column]][(string) $value] ?? throw self::damaged();
            } else {
                $values[$column] = $value !== null && str_ends_with($column, '_at') ? $value.'+00' : $value;
            }
        }

        return $values;
    }

    /**
     * @return array{path: string, mime: string, size_bytes: int, content_hash: string, data: string}
     */
    private static function file(string $path, mixed $content): array
    {
        $bytes = is_string($content) ? base64_decode($content, true) : false;
        if ($bytes === false) {
            throw self::damaged();
        }
        $mime = (string) new finfo(FILEINFO_MIME_TYPE)->buffer($bytes);
        // The name decides what a browser is told, so both must agree.
        if (! isset(self::IMAGES[$mime]) || preg_match('~^images/[\w(][\w .()-]{0,200}\.(?:'.implode('|', self::IMAGES).')$~Di', $path) !== 1) {
            throw new WebsiteRefused("Het bestand {$path} is geen afbeelding die de website mag tonen. Er is niets overgenomen.");
        }

        return ['path' => $path, 'mime' => $mime, 'size_bytes' => strlen($bytes), 'content_hash' => hash('sha256', $bytes), 'data' => base64_encode($bytes)];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function insert(string $table, array $rows): void
    {
        if ($rows !== []) {
            $tenant = ['tenant_id' => $this->tenancy->id()];
            try {
                DB::table('site_'.$table)->insert(array_map(static fn (array $row): array => [...$row, ...$tenant], $rows));
            } catch (QueryException $error) {
                // Its message holds the rows themselves, so that does not go on.
                throw new WebsiteRefused("De database weigert een rij van {$table} (fout {$error->getCode()}). Er is niets overgenomen.");
            }
        }
    }

    /**
     * The checksum of every row, read from the database in the form the website sent it.
     *
     * @return list<string>
     */
    private function stored(string $table): array
    {
        $sums = [];
        foreach (DB::table('site_'.$table, 't')->where('t.tenant_id', $this->tenancy->id())->selectRaw(self::columns($table))->cursor() as $record) {
            $row = self::texts($record);
            if ($table === 'settings' && $row['secret'] === 'true' && $row['value'] !== '') {
                try {
                    $row['value'] = Crypt::decryptString((string) $row['value']);
                } catch (DecryptException) {
                    throw new WebsiteRefused('Een sleutel van de website is na het opslaan niet te openen. Er is niets overgenomen.');
                }
            }
            $sums[] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return $sums;
    }

    /** @return literal-string */
    private static function columns(string $table): string
    {
        if ($table === 'settings') {
            return 't.name, t.value, t.secret::text as secret';
        }
        if ($table === 'files') {
            // Of the image itself, not of what was written about it.
            return "t.path, encode(sha256(decode(t.data, 'base64')), 'hex') as sha256, length(decode(t.data, 'base64'))::text as size";
        }
        $columns = [];
        foreach (WebsiteTables::ROWS[$table] ?? throw self::unknown() as $column) {
            $columns[] = match (true) {
                $column === 'id' => 't.old_id::text as id',
                isset(WebsiteTables::PARENTS[$column]) => '(select p.old_id::text from site_'.WebsiteTables::PARENTS[$column].' p where p.id = t.'.$column.') as '.$column,
                str_ends_with($column, '_at') => 'to_char(t.'.$column." at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS') as ".$column,
                default => 't.'.$column.'::text as '.$column,
            };
        }

        return implode(', ', $columns);
    }

    private static function decode(string $line): stdClass
    {
        try {
            $entry = json_decode($line, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw self::damaged();
        }

        return $entry instanceof stdClass ? $entry : throw self::damaged();
    }

    /**
     * @return array<string, string|null>
     */
    private static function texts(stdClass $row): array
    {
        $texts = [];
        foreach (get_object_vars($row) as $column => $value) {
            if ($value !== null && ! is_string($value)) {
                throw self::damaged();
            }
            $texts[(string) $column] = $value;
        }

        return $texts;
    }

    private static function damaged(): WebsiteRefused
    {
        return new WebsiteRefused('De gegevens van de website zijn beschadigd. Er is niets overgenomen.');
    }

    private static function unknown(): WebsiteRefused
    {
        return new WebsiteRefused('De website stuurt iets wat deze Hub niet kent. Werk allebei bij en probeer het opnieuw. Er is niets overgenomen.');
    }
}
