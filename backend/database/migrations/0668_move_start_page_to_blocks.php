<?php

use App\Domains\Webshop\Content\ContentDefaults;
use App\Domains\Webshop\Content\HomeBlocks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The start page of the webshop becomes a list of blocks under the key `home` (ADR 0177, Melding: TAK-0457). Its content is
 * taken over from the fixed sections in the part `site`, per organisation: the published and the previous version, and
 * the draft when it changes the start page. The part `site` itself stays as it is, so the version before this one still
 * finds its sections. An organisation that never changed the start page gets no row: the shop shows the defaults.
 */
return new class extends Migration
{
    private const string PAGE = "key ~ '^page:[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$'";

    public function up(): void
    {
        // contract: this only widens the check; the version before this one never writes the key `home`.
        $this->allowKeys("'site', 'home', 'menu'");
        foreach (DB::table('shop_content')->where('key', 'site')->orderBy('id')->get() as $site) {
            if (DB::table('shop_content')->where('tenant_id', $site->tenant_id)->where('key', 'home')->exists()) {
                continue;
            }
            $published = self::home($site->published);
            $draft = self::home($site->draft);
            $draft = $draft === ($published ?? HomeBlocks::fromSite(ContentDefaults::site())) ? null : $draft;
            if ($published === null && $draft === null) {
                continue;
            }
            // A previous version with the same start page (only the notice bar changed) is nothing to go back to.
            $previous = self::home($site->previous);
            $previous = $previous === $published ? null : $previous;
            DB::table('shop_content')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $site->tenant_id,
                'key' => 'home',
                'draft' => self::json($draft),
                'published' => self::json($published),
                'previous' => self::json($previous),
                'updated_by' => $site->updated_by,
                'published_by' => $site->published_by,
                'published_at' => $site->published_at,
                'created_at' => $site->created_at,
                'updated_at' => $site->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('shop_content')->where('key', 'home')->delete();
        $this->allowKeys("'site', 'menu'");
    }

    private function allowKeys(string $keys): void
    {
        DB::statement('alter table shop_content drop constraint shop_content_key_check');
        DB::statement("alter table shop_content add constraint shop_content_key_check check (key in ({$keys}) or ".self::PAGE.')');
    }

    /**
     * The start page in a stored version of `site`; null when there is no such version.
     *
     * @return array<string, mixed>|null
     */
    private static function home(mixed $stored): ?array
    {
        $site = is_string($stored) ? json_decode($stored, true) : null;

        return is_array($site) ? HomeBlocks::fromSite($site) : null;
    }

    /**
     * @param  array<string, mixed>|null  $value
     */
    private static function json(?array $value): ?string
    {
        return $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
};
