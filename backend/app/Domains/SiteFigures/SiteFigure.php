<?php

namespace App\Domains\SiteFigures;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What a site last sent about its visitors or about Google (ADR 0195). The site counts; the Hub only keeps and shows it.
 *
 * @property string $id
 * @property string $site
 * @property string $kind
 * @property array<string, mixed> $figures
 * @property CarbonImmutable|null $updated_at
 */
final class SiteFigure extends Model
{
    use BelongsToTenant, HasUuids;

    /** Visits and requests, for each period. */
    public const string VISITS = 'bezoek';

    /** Google Search Console, the last four weeks. */
    public const string SEARCH = 'google';

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['figures' => 'array', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
