<?php

namespace App\Domains\Website\Models;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The blocks of one page, as made in the page builder. Not one of the models of the site: those clear the page cache on
 * every save, and a draft is saved every few seconds. Layouts clears it when visitors get something else.
 *
 * @property string $id
 * @property string|null $updated_by
 * @property string $page_id
 * @property list<array<string, mixed>>|null $draft What is not live yet
 * @property list<array<string, mixed>>|null $published
 * @property list<array<string, mixed>>|null $previous What was live before $published
 * @property bool $live Whether visitors get $published in place of the texts of the page itself
 * @property int $version Goes up with every change; an editor says which one it started from
 * @property CarbonInterface|null $published_at
 */
#[Unguarded]
final class PageLayout extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'site_page_layouts';

    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'previous' => 'array',
            'live' => 'boolean',
            'version' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /** The published blocks of a page that is live in the page builder; null for a page with the ordinary editor. */
    public static function liveBlocks(Page $page): ?self
    {
        return self::query()->where('page_id', $page->id)->where('live', true)->whereNotNull('published')->first(['id', 'page_id', 'published']);
    }
}
