<?php

namespace App\Domains\News;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * When a user last looked at the page Nieuws. One row per user.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property CarbonImmutable $seen_at
 */
final class NewsRead extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'news_reads';

    /** @var list<string> */
    protected $fillable = ['user_id', 'seen_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'seen_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
