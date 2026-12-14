<?php

namespace App\Domains\News;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of the version log ("Wat is nieuw in de app").
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $version
 * @property int $ordering
 * @property CarbonImmutable $released_on
 * @property string $title
 * @property list<array{text: string, for?: list<string>}> $items
 */
final class ReleaseNote extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'release_notes';

    /** @var list<string> */
    protected $fillable = ['version', 'ordering', 'released_on', 'title', 'items'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ordering' => 'integer',
            'released_on' => 'immutable_date',
            'items' => 'array',
        ];
    }
}
