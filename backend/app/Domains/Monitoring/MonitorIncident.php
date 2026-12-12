<?php

namespace App\Domains\Monitoring;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One incident of the monitoring (ADR 0116): opened when a check fails, kept up to date while it keeps failing and
 * resolved when it passes again. At most one open incident per check (unique index `monitor_incidents_one_open`).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $check_key
 * @property string $severity
 * @property string $state
 * @property string $title
 * @property string $message
 * @property CarbonImmutable $first_at
 * @property CarbonImmutable $last_at
 * @property CarbonImmutable|null $resolved_at
 * @property int $occurrences
 * @property CarbonImmutable|null $notified_at
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $resolved_notified_at
 * @property string $notify_error
 */
final class MonitorIncident extends Model
{
    use BelongsToTenant, HasUuids;

    public const string OPEN = 'open';

    public const string RESOLVED = 'opgelost';

    public const array COLUMNS = [
        'id', 'check_key', 'severity', 'state', 'title', 'message', 'first_at', 'last_at', 'resolved_at', 'occurrences',
        'notified_at', 'reminded_at', 'resolved_notified_at', 'notify_error',
    ];

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'check_key', 'severity', 'state', 'title', 'message', 'first_at', 'last_at', 'resolved_at', 'occurrences',
        'notified_at', 'reminded_at', 'resolved_notified_at', 'notify_error',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'first_at' => 'immutable_datetime',
            'last_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'notified_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
            'resolved_notified_at' => 'immutable_datetime',
            'occurrences' => 'integer',
        ];
    }

    /**
     * The incident as the screen shows it (no tenant id).
     *
     * @return array{id: string, key: string, severity: string, state: string, title: string, message: string, first_at: string, last_at: string, resolved_at: string, occurrences: int, notified_at: string, notify_error: string}
     */
    public function toView(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->check_key,
            'severity' => $this->severity,
            'state' => $this->state,
            'title' => $this->title,
            'message' => $this->message,
            'first_at' => $this->first_at->toIso8601String(),
            'last_at' => $this->last_at->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String() ?? '',
            'occurrences' => $this->occurrences,
            'notified_at' => $this->notified_at?->toIso8601String() ?? '',
            'notify_error' => $this->notify_error,
        ];
    }
}
