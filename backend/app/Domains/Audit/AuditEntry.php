<?php

namespace App\Domains\Audit;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One security-relevant event. Append-only: written through AuditLog, never updated or deleted by the app.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $event
 * @property string|null $user_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, scalar|null>|null $context
 * @property CarbonImmutable $occurred_at
 */
final class AuditEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    protected $table = 'audit_log';

    /** @var list<string> */
    protected $fillable = ['event', 'user_id', 'ip_address', 'user_agent', 'context', 'occurred_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'context' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
