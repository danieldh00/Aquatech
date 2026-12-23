<?php

namespace App\Domains\Quotes\Instalments;

use App\Domains\Quotes\Quote;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderData;
use Carbon\CarbonImmutable;

/**
 * When the moment of an instalment comes, read from what already happens: the acceptance, the planned date and status of
 * the work order, and the sales orders of the quote. An own moment never comes by itself; someone presses the button.
 */
final class InstalmentMoments
{
    /**
     * @param  list<WorkOrder>  $workOrders  not cancelled, first planned first
     * @param  list<string>  $orders  the statuses of the sales orders that are not cancelled
     */
    private function __construct(private readonly array $workOrders, private readonly array $orders, private readonly int $materialDays, private readonly CarbonImmutable $today) {}

    public static function of(Quote $quote, int $materialDays, CarbonImmutable $today): self
    {
        return new self(
            array_values(WorkOrder::live()->select(['id', 'status', 'planned_date', 'days'])->where('quote_id', $quote->id)->orderByRaw('planned_date nulls last')->orderBy('created_at')->get()->all()),
            array_values(array_filter(WebOrder::query()->where('quote_id', $quote->id)->where('status', '<>', WebOrder::CANCELLED)->pluck('status')->all(), is_string(...))),
            $materialDays, $today,
        );
    }

    /** Whether the moment is there. */
    public function reached(QuoteInstalment $row): bool
    {
        $started = array_any($this->workOrders, static fn (WorkOrder $workOrder): bool => in_array($workOrder->status, [WorkOrder::BUSY, WorkOrder::DONE], true));
        $expected = $this->expected($row);
        $passed = $expected !== null && $expected->lessThanOrEqualTo($this->today);

        return match ($row->moment) {
            PaymentSchedules::ACCEPTED => true,
            PaymentSchedules::BEFORE_MATERIAL => $started || $passed || ($this->workOrders === [] && $this->orders !== []),
            PaymentSchedules::START => $started || $passed,
            PaymentSchedules::HALFWAY => $passed || $this->delivered(),
            PaymentSchedules::DELIVERY => $this->delivered(),
            PaymentSchedules::ON_DATE => $passed,
            default => false,
        };
    }

    /** The day the moment is expected; null when nothing is planned. */
    public function expected(QuoteInstalment $row): ?CarbonImmutable
    {
        if ($row->moment === PaymentSchedules::ON_DATE) {
            return $row->due_on;
        }
        $first = $this->workOrders[0] ?? null;
        if ($first?->planned_date === null) {
            return null;
        }
        $days = WorkOrderData::workDays($first->planned_date->toDateString(), $first->days);

        return match ($row->moment) {
            PaymentSchedules::BEFORE_MATERIAL => $first->planned_date->subDays($this->materialDays),
            PaymentSchedules::START => $first->planned_date,
            PaymentSchedules::HALFWAY => CarbonImmutable::parse($days[intdiv(count($days), 2)] ?? $days[0]),
            PaymentSchedules::DELIVERY => CarbonImmutable::parse($days[count($days) - 1] ?? $days[0]),
            default => null,
        };
    }

    /** The job is done: every work order is finished, or without one every sales order is shipped. */
    public function delivered(): bool
    {
        if ($this->workOrders !== []) {
            return array_all($this->workOrders, static fn (WorkOrder $workOrder): bool => $workOrder->status === WorkOrder::DONE);
        }

        return $this->orders !== [] && array_all($this->orders, static fn (string $status): bool => $status === WebOrder::SHIPPED);
    }
}
