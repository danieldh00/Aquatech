<?php

namespace App\Domains\Portal;

use App\Domains\Invoices\Invoice;
use App\Domains\Klanten\Customer;
use App\Domains\Locations\Locations;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanSummary;
use App\Domains\Quotes\Quote;
use App\Domains\WorkOrders\Appointments;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderData;
use App\Domains\WorkOrders\WorkOrderPhotos;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Mijn portaal (ADR 0083): what a customer with an account sees of their own business. The customer is the customer
 * card linked to the signed-in account (`customers.user_id`); everything is looked up by that customer and the tenant
 * (global scope), never by an id from the browser alone. Internal fields (internal notes, hours, instructions,
 * material, prices of a draft) never leave this class. The crew of a work order (the installer who comes) is shown to the
 * customer as `installer`, like the old portal did.
 */
final class CustomerPortal
{
    public function __construct(private readonly WorkOrderPhotos $photos) {}

    /** The customer card of this account, or null (a staff member, or an anonymised customer). */
    public function customerOf(User $user): ?Customer
    {
        return Customer::query()->select(['id', 'name', 'user_id'])->where('user_id', $user->id)->whereNull('anonymized_at')->first();
    }

    /** Like customerOf, but a 404 when the account has no customer card. */
    public function requireCustomer(User $user): Customer
    {
        return $this->customerOf($user) ?? throw new NotFoundHttpException;
    }

    /**
     * The overview: quotes (not drafts), work orders, invoices (final and paid) and plans of this customer.
     *
     * @return array{quotes: array<int, array<string, mixed>>, work_orders: array<int, array<string, mixed>>, invoices: array<int, array<string, mixed>>, plans: array<int, array<string, mixed>>}
     */
    public function overview(Customer $customer): array
    {
        $quotes = Quote::query()->select(['id', 'number', 'status', 'title', 'quote_date', 'valid_until', 'total_cents', 'responded_at', 'updated_at'])
            ->where('customer_id', $customer->id)->where('status', '<>', Quote::DRAFT)->whereNull('deleted_at')
            ->orderByDesc('quote_date')->orderByDesc('number')->limit(200)->get();
        $workOrders = $this->workOrders($customer)->orderByDesc('planned_date')->orderByDesc('number')->limit(200)->get(WorkOrder::COLUMNS);
        $invoices = Invoice::query()->select(['id', 'number', 'status', 'kind', 'invoice_date', 'due_date', 'total_cents', 'paid_at'])
            ->where('customer_id', $customer->id)->whereIn('status', [Invoice::FINAL, Invoice::PAID])
            ->orderByDesc('invoice_date')->orderByDesc('number')->limit(200)->get();
        $plans = Plan::query()->select(['id', 'title', 'address', 'review_status', 'updated_at'])
            ->selectRaw("data->'areas' as areas_json")
            ->selectRaw("case when jsonb_typeof(data->'sprinklers') = 'array' then jsonb_array_length(data->'sprinklers') else 0 end as sprinkler_count")
            ->where('customer_id', $customer->id)->whereNull('deleted_at')->whereNull('archived_at')
            ->orderByDesc('updated_at')->limit(200)->get();

        return [
            'quotes' => $quotes->map(fn (Quote $quote): array => [
                'id' => $quote->id, 'number' => $quote->number, 'status' => $quote->status, 'title' => $quote->title,
                'quote_date' => $quote->quote_date->toDateString(), 'valid_until' => $quote->valid_until->toDateString(),
                'total_cents' => $quote->total_cents, 'open' => $quote->status === Quote::SENT && ! $quote->isExpired(),
                'updated_at' => $quote->updated_at?->toIso8601String(),
            ])->values()->all(),
            'work_orders' => $workOrders->map(fn (WorkOrder $workOrder): array => $this->workOrderItem($workOrder))->values()->all(),
            'invoices' => $invoices->map(fn (Invoice $invoice): array => [
                'id' => $invoice->id, 'number' => $invoice->number, 'status' => $invoice->status, 'kind' => $invoice->kind,
                'invoice_date' => $invoice->invoice_date->toDateString(), 'due_date' => $invoice->due_date->toDateString(),
                'total_cents' => $invoice->total_cents,
            ])->values()->all(),
            'plans' => $plans->map(fn (Plan $plan): array => [
                'id' => $plan->id, 'title' => $plan->title, 'address' => $plan->address, 'review_status' => $plan->review_status,
                'updated_at' => $plan->updated_at?->toIso8601String(), 'summary' => $this->planSummary($plan),
            ])->values()->all(),
        ];
    }

    /**
     * One work order of this customer as a delivery file: the appointment, the steps and whether they are done, the
     * delivery report and the photos the company shares with the customer.
     *
     * @return array<string, mixed>
     */
    public function workOrder(Customer $customer, string $id): array
    {
        $workOrder = $this->ownWorkOrder($customer, $id);
        /** @var array{steps?: list<array{title?: string, phase?: string, done?: bool}>, report?: array{notes?: string, completed_on?: string, signed_by?: string}, design?: mixed, zones?: list<array{name?: string, kind?: string, parts?: string}>, materials?: list<array{code?: string, description?: string, quantity_hundredths?: int, unit?: string}>} $data */
        $data = $workOrder->data;

        return [
            ...$this->workOrderItem($workOrder),
            'appointment' => $this->appointmentOf($workOrder),
            'steps' => array_map(fn (array $step): array => [
                'title' => (string) ($step['title'] ?? ''), 'phase' => (string) ($step['phase'] ?? ''), 'phase_label' => WorkOrderData::PHASES[$step['phase'] ?? ''] ?? '', 'done' => ($step['done'] ?? false) === true,
            ], $data['steps'] ?? []),
            'design' => Locations::designOf($data['design'] ?? null),
            'zones' => array_map(fn (array $zone): array => ['name' => (string) ($zone['name'] ?? ''), 'kind' => (string) ($zone['kind'] ?? ''), 'parts' => (string) ($zone['parts'] ?? '')], $data['zones'] ?? []),
            'materials' => array_values(array_map(fn (array $material): array => [
                'code' => (string) ($material['code'] ?? ''), 'description' => (string) ($material['description'] ?? ''),
                'quantity_hundredths' => (int) ($material['quantity_hundredths'] ?? 0), 'unit' => (string) ($material['unit'] ?? ''),
            ], array_filter($data['materials'] ?? [], fn (array $material): bool => (int) ($material['quantity_hundredths'] ?? 0) > 0 && WorkOrderData::customerSees($material)))),
            'report' => [
                'notes' => (string) ($data['report']['notes'] ?? ''),
                'completed_on' => (string) ($data['report']['completed_on'] ?? ''),
                'signed_by' => (string) ($data['report']['signed_by'] ?? ''),
            ],
            'photos' => array_map(fn (array $photo): array => [
                'id' => $photo['id'], 'kind' => $photo['kind'], 'caption' => $photo['caption'], 'taken_at' => $photo['taken_at'], 'created_at' => $photo['created_at'],
            ], $this->photos->list($workOrder->id, true)),
        ];
    }

    /**
     * The appointment as the public page shows it; an unshared link counts as waiting, because the customer answers here.
     *
     * @return array<string, mixed>
     */
    public function appointmentOf(WorkOrder $workOrder): array
    {
        $view = Appointments::publicView($workOrder);
        if (is_array($view['appointment']) && ($view['appointment']['state'] ?? null) === 'niet_gedeeld') {
            $view['appointment']['state'] = 'wacht';
        }

        return $view;
    }

    /** A work order of this customer (not deleted), or a 404. */
    public function ownWorkOrder(Customer $customer, string $id): WorkOrder
    {
        return $this->workOrders($customer)->whereKey($id)->first(WorkOrder::COLUMNS) ?? throw new NotFoundHttpException;
    }

    /** A quote of this customer that is not a draft, or a 404. */
    public function ownQuote(Customer $customer, string $id): Quote
    {
        $quote = Quote::query()->select(['id'])->where('customer_id', $customer->id)->where('status', '<>', Quote::DRAFT)->whereNull('deleted_at')->whereKey($id)->first();

        return $quote ?? throw new NotFoundHttpException;
    }

    /** A final or paid invoice of this customer, or a 404. */
    public function ownInvoice(Customer $customer, string $id): Invoice
    {
        $invoice = Invoice::query()->select(['id'])->where('customer_id', $customer->id)->whereIn('status', [Invoice::FINAL, Invoice::PAID])->whereKey($id)->first();

        return $invoice ?? throw new NotFoundHttpException;
    }

    /**
     * The numbers of a plan for its tile (areas, sprinklers), from the columns the overview selects.
     *
     * @return array{areas: int, sprinklers: int}
     */
    private function planSummary(Plan $plan): array
    {
        $attributes = $plan->getAttributes();
        $areas = is_string($attributes['areas_json'] ?? null) ? json_decode($attributes['areas_json'], true) : null;
        $summary = PlanSummary::of($areas, is_numeric($attributes['sprinkler_count'] ?? null) ? (int) $attributes['sprinkler_count'] : 0, 0, 0);

        return ['areas' => $summary['areas'], 'sprinklers' => $summary['sprinklers']];
    }

    /**
     * @return Builder<WorkOrder>
     */
    private function workOrders(Customer $customer): Builder
    {
        return WorkOrder::query()->where('customer_id', $customer->id)->whereNull('deleted_at');
    }

    /** Whether the customer can still answer the appointment: open or planned work from today on. */
    private static function answerable(WorkOrder $workOrder): bool
    {
        return in_array($workOrder->status, [WorkOrder::OPEN, WorkOrder::PLANNED], true)
            && $workOrder->planned_date !== null && $workOrder->planned_date->toDateString() >= Appointments::today();
    }

    /**
     * @return array<string, mixed>
     */
    private function workOrderItem(WorkOrder $workOrder): array
    {
        $state = Appointments::stateOf($workOrder)['state'];
        $progress = WorkOrderData::progress($workOrder->data);

        return [
            'id' => $workOrder->id, 'number' => $workOrder->number, 'title' => $workOrder->title, 'status' => $workOrder->status,
            'status_label' => WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status,
            'planned_date' => $workOrder->planned_date?->toDateString(), 'start_time' => $workOrder->start_time, 'end_time' => $workOrder->end_time,
            'days' => $workOrder->days,
            'address' => $workOrder->address, 'installer' => $workOrder->crew, 'quote_id' => $workOrder->quote_id, 'quote_number' => $workOrder->quote_number,
            'progress' => ['steps' => $progress['steps'], 'done' => $progress['done'], 'pct' => $progress['pct']],
            'completed_on' => is_array($workOrder->data['report'] ?? null) && is_string($workOrder->data['report']['completed_on'] ?? null) ? $workOrder->data['report']['completed_on'] : '',
            // The installatiedossier of the address (ADR 0101); null without address.
            'location' => Locations::keyOf($workOrder->address),
            // Whether the link was shared does not matter here: a coming appointment without an answer waits for the
            // customer. Work that is done, cancelled or in the past asks nothing any more (Melding: TAK-0395).
            'appointment_state' => in_array($state, ['wacht', 'niet_gedeeld'], true) ? (self::answerable($workOrder) ? 'wacht' : 'geen') : $state,
        ];
    }
}
