<?php

namespace App\Domains\News;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A message on the page Nieuws, for the staff only or for everyone (customers too).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $title
 * @property string $body
 * @property string $audience
 * @property bool $pinned
 * @property string|null $author_id
 * @property string $author_name
 * @property CarbonImmutable $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class NewsItem extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'news';

    /** @var list<string> */
    protected $fillable = ['title', 'body', 'audience', 'pinned'];

    /** The columns every reader needs; the body is small enough (max 4000 characters) to send along. */
    public const array COLUMNS = ['id', 'title', 'body', 'audience', 'pinned', 'author_id', 'author_name', 'published_at', 'updated_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pinned' => 'boolean',
            'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
