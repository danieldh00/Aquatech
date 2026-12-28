<?php

namespace App\Domains\WorkOrders;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A line of Meerwerk on a work order (ADR 0170): an extra article or extra hours, outside what was agreed. It only goes
 * onto an invoice after approval, and `invoice_id` remembers which one, so it is billed once.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_order_id
 * @property string $kind
 * @property string $status
 * @property string|null $article_id
 * @property string $code
 * @property string $description
 * @property string $unit
 * @property int $quantity_hundredths
 * @property int|null $unit_price_cents
 * @property int $vat_rate
 * @property string|null $client_id
 * @property string|null $created_by
 * @property string $created_by_name
 * @property CarbonImmutable|null $submitted_at
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $invoice_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class WorkOrderExtra extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'work_order_extras';

    public const string ARTICLE = 'artikel';

    public const string HOURS = 'uren';

    public const string DRAFT = 'concept';

    public const string SENT = 'verstuurd';

    public const string APPROVED = 'goedgekeurd';

    public const string NOT_CHARGED = 'niet_doorberekend';

    /** Statuses that still wait for the installer or the administrator. */
    public const array OPEN = [self::DRAFT, self::SENT];

    public const array STATUSES = [
        self::DRAFT => 'Concept', self::SENT => 'Wacht op goedkeuring', self::APPROVED => 'Goedgekeurd', self::NOT_CHARGED => 'Niet doorberekend',
    ];

    public const array COLUMNS = [
        'id', 'work_order_id', 'kind', 'status', 'article_id', 'code', 'description', 'unit', 'quantity_hundredths', 'unit_price_cents', 'vat_rate',
        'client_id', 'created_by', 'created_by_name', 'submitted_at', 'decided_by', 'decided_at', 'invoice_id', 'created_at', 'updated_at',
    ];

    /**
     * The hours (hundredths) of these Meerwerk lines, whatever was decided. They are part of the booked day, so whoever
     * counts booked hours next to Meerwerk takes them off (ADR 0170).
     *
     * @param  iterable<self>  $extras
     */
    public static function hours(iterable $extras): int
    {
        $hundredths = 0;
        foreach ($extras as $extra) {
            $hundredths += $extra->kind === self::HOURS ? $extra->quantity_hundredths : 0;
        }

        return $hundredths;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_hundredths' => 'integer', 'unit_price_cents' => 'integer', 'vat_rate' => 'integer',
            'submitted_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
