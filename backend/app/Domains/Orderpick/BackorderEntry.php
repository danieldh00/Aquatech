<?php

namespace App\Domains\Orderpick;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the backorder log (TAK-0023): pieces of an order line that stayed behind at a pick, and why.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $web_order_id
 * @property string $web_order_line_id
 * @property int $qty
 * @property string $reason
 * @property string|null $actor_id
 * @property string $actor_name
 * @property int|null $stock_before
 * @property int|null $stock_after
 * @property CarbonImmutable|null $created_at
 */
final class BackorderEntry extends Model
{
    use BelongsToTenant, HasUuids;

    /** The picker found too little in the warehouse. */
    public const string REASON_SHORT = 'onvoldoende_voorraad';

    /** The system stock was wrong: it is corrected to what the picker counted. */
    public const string REASON_WRONG = 'voorraad_klopte_niet';

    public const array REASONS = [self::REASON_SHORT, self::REASON_WRONG];

    protected $table = 'web_order_backorder_log';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['web_order_id', 'web_order_line_id', 'qty', 'reason', 'actor_id', 'actor_name', 'stock_before', 'stock_after'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['qty' => 'integer', 'stock_before' => 'integer', 'stock_after' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
