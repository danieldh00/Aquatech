<?php

namespace App\Domains\Webshop\Returns;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A return of a webshop order (ADR 0057).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $web_order_id
 * @property string $number
 * @property string $status
 * @property string $reason
 * @property string $note
 * @property string $decision_note
 * @property bool|null $restocked
 * @property string|null $decided_by
 * @property string|null $completed_by
 * @property string|null $entered_by the employee who entered it; null when the customer asked
 * @property string|null $entered_by_name
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class WebReturn extends Model
{
    use BelongsToTenant, HasUuids;

    public const string REQUESTED = 'aangevraagd';

    public const string APPROVED = 'goedgekeurd';

    public const string REFUSED = 'afgewezen';

    public const string WITHDRAWN = 'ingetrokken';

    public const string COMPLETED = 'afgerond';

    public const array STATUSES = [self::REQUESTED, self::APPROVED, self::REFUSED, self::WITHDRAWN, self::COMPLETED];

    /** Reasons the customer can pick, as in the old shop. */
    public const array REASONS = ['niet_nodig', 'verkeerd', 'defect', 'anders'];

    public const array COLUMNS = [
        'id', 'web_order_id', 'number', 'status', 'reason', 'note', 'decision_note', 'restocked', 'decided_at', 'completed_at',
        'entered_by', 'entered_by_name', 'created_at', 'updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'restocked' => 'boolean',
            'decided_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<WebReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(WebReturnLine::class);
    }
}
