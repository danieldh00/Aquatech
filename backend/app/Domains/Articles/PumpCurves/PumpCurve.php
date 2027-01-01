<?php

namespace App\Domains\Articles\PumpCurves;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The measuring points of one article (Melding: TAK-0637), sorted by flow.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property list<array{flow: int|float, head: int|float}> $points flow in m³ per hour, head in metres
 */
final class PumpCurve extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'article_pump_curves';

    /** @var list<string> */
    protected $fillable = ['article_id', 'points'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['points' => 'array'];
    }
}
