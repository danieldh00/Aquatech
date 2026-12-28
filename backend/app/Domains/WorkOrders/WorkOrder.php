<?php

namespace App\Domains\WorkOrders;

use App\Domains\Stock\Reservations;
use App\Domains\Stock\StockReservation;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A work order (ADR 0080): from an accepted quote, or on its own. The plan of the work (steps, planned material, zones,
 * nozzle settings, delivery report) is the jsonb document `data`; WorkOrderData cleans it. A deleted work order keeps
 * its row (`deleted_at`), so its number never comes back and it can be restored.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string $status
 * @property string $title
 * @property string|null $owner_id
 * @property string|null $assignee_id
 * @property string|null $customer_id
 * @property string|null $quote_id
 * @property string|null $quote_number
 * @property string|null $web_order_id
 * @property string|null $web_order_number
 * @property bool $order_material
 * @property string|null $plan_id
 * @property string|null $plan_title
 * @property array<string, string> $customer
 * @property string $customer_name
 * @property string $address
 * @property CarbonImmutable|null $planned_date
 * @property string|null $start_time
 * @property string|null $end_time
 * @property int $days
 * @property int $revision
 * @property string $crew
 * @property string $instructions
 * @property string $site_notes
 * @property string $internal_note
 * @property array<string, mixed> $data
 * @property string|null $share_hash
 * @property string|null $share_token
 * @property CarbonImmutable|null $shared_at
 * @property CarbonImmutable|null $viewed_at
 * @property CarbonImmutable|null $sent_at
 * @property string|null $sent_to
 * @property string|null $mail_error why the last appointment mail never left
 * @property list<array<array-key, mixed>> $appointment
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class WorkOrder extends Model
{
    use BelongsToTenant, HasUuids;

    public const string OPEN = 'open';

    public const string PLANNED = 'gepland';

    public const string BUSY = 'bezig';

    public const string DONE = 'gereed';

    public const string CANCELLED = 'geannuleerd';

    /** Every status with its label, in the order of the flow. */
    public const array STATUSES = [self::OPEN => 'Nieuw', self::PLANNED => 'Gepland', self::BUSY => 'In uitvoering', self::DONE => 'Gereed', self::CANCELLED => 'Geannuleerd'];

    /** Statuses after which the registration is closed for whoever has no right `planning`. */
    public const array LOCKED = [self::DONE, self::CANCELLED];

    /** Statuses whose material is still reserved. */
    public const array OPEN_STATUSES = [self::OPEN, self::PLANNED, self::BUSY];

    /** The columns every reader of a work order needs; never SELECT *. */
    public const array COLUMNS = [
        'id', 'number', 'status', 'title', 'owner_id', 'assignee_id', 'customer_id', 'quote_id', 'quote_number', 'web_order_id', 'web_order_number', 'order_material',
        'plan_id', 'plan_title',
        'customer', 'customer_name', 'address', 'planned_date', 'start_time', 'end_time', 'days', 'crew', 'instructions', 'site_notes',
        'internal_note', 'data', 'revision', 'completed_at', 'archived_at', 'deleted_at', 'created_at', 'updated_at',
        'share_hash', 'share_token', 'shared_at', 'viewed_at', 'sent_at', 'sent_to', 'appointment',
    ];

    /** The columns of the lists (the document `data` only for the summary and progress). */
    public const array LIST_COLUMNS = [
        'id', 'number', 'status', 'title', 'owner_id', 'assignee_id', 'customer_id', 'quote_id', 'quote_number', 'web_order_id', 'web_order_number', 'customer_name', 'address',
        'planned_date', 'start_time', 'end_time', 'days', 'instructions', 'data', 'revision', 'archived_at', 'created_at', 'updated_at',
        'share_hash', 'appointment',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::OPEN,
        'days' => 1,
        'crew' => '',
        'instructions' => '',
        'site_notes' => '',
        'internal_note' => '',
        'customer_name' => '',
        'address' => '',
        'title' => '',
        'appointment' => '[]',
        'order_material' => false,
    ];

    /**
     * Route model binding without SELECT *: only the known columns, within the organisation, never a deleted work order.
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return is_string($value) ? self::query()->select(self::COLUMNS)->whereKey($value)->whereNull('deleted_at')->first() : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer' => 'array',
            'data' => 'array',
            'appointment' => 'array',
            'order_material' => 'boolean',
            'days' => 'integer',
            'revision' => 'integer',
            'planned_date' => 'immutable_date',
            'completed_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'shared_at' => 'immutable_datetime',
            'viewed_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function isLocked(): bool
    {
        return in_array($this->status, self::LOCKED, true);
    }

    /**
     * The finished and cancelled work orders that may go to the archive. Not a finished one that still reserves stock: its
     * material is not booked off yet, and in the archive nobody sees that any more (heldBack).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function archivable(Builder $query): void
    {
        $query->whereNull('archived_at')->where(static fn (Builder $closed): Builder => $closed->where('status', self::CANCELLED)
            ->orWhere(static fn (Builder $done): Builder => $done->where('status', self::DONE)->whereNotIn('id', self::reserving())));
    }

    /**
     * The finished work orders that stay out of the archive until their nacalculatie is final.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function heldBack(Builder $query): void
    {
        $query->whereNull('archived_at')->where('status', self::DONE)->whereIn('id', self::reserving());
    }

    /**
     * @return Builder<StockReservation>
     */
    private static function reserving(): Builder
    {
        return StockReservation::query()->select(Reservations::WORK_ORDER)->whereNotNull(Reservations::WORK_ORDER);
    }

    /**
     * The work orders that count for their quote or sales order: not deleted and not cancelled. There is at most one per quote and
     * per sales order (indexes work_orders_one_per_quote and work_orders_web_order_live).
     *
     * @return Builder<self>
     */
    public static function live(): Builder
    {
        return self::query()->whereNull('deleted_at')->where('status', '!=', self::CANCELLED);
    }
}
