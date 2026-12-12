<?php

namespace App\Domains\Invoices\Visma;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line in the log of the Visma connection (ADR 0051).
 *
 * @property string $id
 * @property string $tenant_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $last_at
 * @property string $kind
 * @property string $direction
 * @property bool $ok
 * @property string $source
 * @property string $actor
 * @property string $reference
 * @property string $message
 * @property int $repeat_count
 */
final class VismaLogEntry extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'visma_log';

    public $timestamps = false;

    public const array COLUMNS = ['id', 'created_at', 'last_at', 'kind', 'direction', 'ok', 'source', 'actor', 'reference', 'message', 'repeat_count'];

    /** @var list<string> */
    protected $fillable = ['created_at', 'last_at', 'kind', 'direction', 'ok', 'source', 'actor', 'reference', 'message', 'repeat_count'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'last_at' => 'immutable_datetime', 'ok' => 'boolean', 'repeat_count' => 'integer'];
    }
}
