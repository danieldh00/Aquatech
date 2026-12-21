<?php

namespace App\Domains\Monitoring\Health;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One urgent log entry for the health API (Melding: TAK-0314). Written only through HealthLog, already scrubbed.
 *
 * @property string $id
 * @property string $tenant_id
 * @property int $seq order and cursor, given by the database
 * @property string $level error, critical, alert or emergency
 * @property CarbonImmutable $logged_at
 * @property string $message
 * @property string $fingerprint
 * @property array<string, int|float|bool|string>|null $context
 */
final class HealthLogEntry extends Model
{
    use BelongsToTenant, HasUuids;

    /** From low to high: `min_level` returns its own level and everything to the right. */
    public const array LEVELS = ['error', 'critical', 'alert', 'emergency'];

    public $timestamps = false;

    protected $table = 'health_log_entries';

    /** @var list<string> */
    protected $fillable = ['level', 'logged_at', 'message', 'fingerprint', 'context'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['logged_at' => 'immutable_datetime', 'context' => 'array', 'seq' => 'integer'];
    }
}
