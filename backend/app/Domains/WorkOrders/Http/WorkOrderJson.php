<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\Appointments;
use App\Domains\WorkOrders\InstallationWork;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderData;
use App\Domains\WorkOrders\WorkOrderHour;
use App\Domains\WorkOrders\WorkOrderMaterial;

/**
 * The JSON shapes of the work order API (ADR 0080): explicit fields, never the model as a whole.
 */
final class WorkOrderJson
{
    /**
     * A work order in the list: the planning fields, a short summary and the progress.
     *
     * @param  array{minutes: int, materials: int}|null  $logged
     * @return array<string, mixed>
     */
    public static function item(WorkOrder $workOrder, ?array $logged = null, ?string $assigneeName = null): array
    {
        $appointment = Appointments::stateOf($workOrder);
        $data = WorkOrderData::clean($workOrder->data);

        return [
            'id' => $workOrder->id,
            'number' => $workOrder->number,
            'status' => $workOrder->status,
            'status_label' => WorkOrder::STATUSES[$workOrder->status] ?? $workOrder->status,
            'title' => $workOrder->title,
            'customer_name' => $workOrder->customer_name,
            'address' => $workOrder->address,
            'customer_id' => $workOrder->customer_id,
            'quote_id' => $workOrder->quote_id,
            'quote_number' => $workOrder->quote_number,
            'web_order_id' => $workOrder->web_order_id,
            'web_order_number' => $workOrder->web_order_number,
            'assignee_id' => $workOrder->assignee_id,
            'assignee_name' => $assigneeName,
            'planned_date' => $workOrder->planned_date?->toDateString(),
            'start_time' => $workOrder->start_time,
            'end_time' => $workOrder->end_time,
            'days' => $workOrder->days,
            'summary' => WorkOrderData::summary($workOrder->instructions, $workOrder->data),
            'progress' => WorkOrderData::progress($data),
            // The time on site plus the travel of one working day: what the planning reserves on each day.
            'day_hours' => InstallationWork::dayHours($data, $workOrder->days),
            // State of the appointment with the customer (geen, niet_gedeeld, wacht, bevestigd, ander_moment).
            'appointment_state' => $appointment['state'],
            // What the customer wrote when asking for another moment (the planning shows it next to the work order).
            'appointment_reason' => $appointment['state'] === 'ander_moment' ? ($appointment['response']['reason'] ?? '') : '',
            'logged' => $logged ?? ['minutes' => 0, 'materials' => 0],
            'revision' => $workOrder->revision,
            'updated_at' => $workOrder->updated_at?->toIso8601String(),
            'deleted_at' => $workOrder->deleted_at?->toIso8601String(),
            'archived' => $workOrder->archived_at !== null,
        ];
    }

    /**
     * The whole work order for the detail screen. The internal note only for staff (this API is staff only).
     *
     * @param  array{hours: list<WorkOrderHour>, materials: list<WorkOrderMaterial>}  $log
     * @param  list<array<string, mixed>>|null  $invoices  null without the right `facturen`
     * @param  array<string, mixed>  $share  the appointment link (Appointments::shareOf)
     * @return array<string, mixed>
     */
    public static function detail(WorkOrder $workOrder, array $log, ?array $invoices, ?string $assigneeName, string $viewerId, bool $canPlan, array $share = [], int $photos = 0, bool $costingFinal = false): array
    {
        $minutes = 0;
        foreach ($log['hours'] as $hour) {
            $minutes += $hour->minutes;
        }

        return [
            ...self::item($workOrder, ['minutes' => $minutes, 'materials' => count($log['materials'])], $assigneeName),
            'owner_id' => $workOrder->owner_id,
            // Whether the sales order handed its material over (ADR 0170); else that order delivers and invoices it.
            'order_material' => $workOrder->order_material,
            'plan_id' => $workOrder->plan_id,
            'plan_title' => $workOrder->plan_title,
            'customer' => $workOrder->customer,
            'crew' => $workOrder->crew,
            'instructions' => $workOrder->instructions,
            'site_notes' => $workOrder->site_notes,
            'internal_note' => $workOrder->internal_note,
            'data' => WorkOrderData::clean($workOrder->data),
            'locked' => $workOrder->isLocked(),
            // After a final nacalculatie nobody registers any more.
            'costing_final' => $costingFinal,
            'work_days' => $workOrder->planned_date === null ? [] : WorkOrderData::workDays($workOrder->planned_date->toDateString(), $workOrder->days),
            'hours' => array_map(static fn (WorkOrderHour $hour): array => self::hour($hour, $viewerId, $canPlan && ! $costingFinal, $workOrder->isLocked()), $log['hours']),
            'materials' => array_map(static fn (WorkOrderMaterial $material): array => self::material($material, $viewerId, $canPlan && ! $costingFinal, $workOrder->isLocked()), $log['materials']),
            'invoices' => $invoices,
            'appointment' => Appointments::stateOf($workOrder),
            'share' => $share,
            'photo_count' => $photos,
            'created_at' => $workOrder->created_at?->toIso8601String(),
        ];
    }

    /**
     * A line of booked hours, with whether the viewer may change it.
     *
     * @return array<string, mixed>
     */
    public static function hour(WorkOrderHour $hour, string $viewerId, bool $canPlan, bool $locked): array
    {
        return [
            'id' => $hour->id, 'user_id' => $hour->user_id, 'user_name' => $hour->user_name, 'work_date' => $hour->work_date->toDateString(),
            'start_time' => $hour->start_time, 'end_time' => $hour->end_time, 'break_minutes' => $hour->break_minutes, 'minutes' => $hour->minutes,
            'kind' => $hour->kind, 'step_id' => $hour->step_id, 'note' => $hour->note,
            'editable' => $canPlan || (! $locked && $hour->user_id === $viewerId),
        ];
    }

    /**
     * A line of used material, with whether the viewer may change it.
     *
     * @return array<string, mixed>
     */
    public static function material(WorkOrderMaterial $material, string $viewerId, bool $canPlan, bool $locked): array
    {
        return [
            'id' => $material->id, 'user_id' => $material->user_id, 'user_name' => $material->user_name, 'used_on' => $material->used_on->toDateString(),
            'article_id' => $material->article_id, 'code' => $material->code, 'description' => $material->description, 'unit' => $material->unit,
            'quantity_hundredths' => $material->quantity_hundredths, 'unit_price_cents' => $material->unit_price_cents, 'vat_rate' => $material->vat_rate, 'note' => $material->note,
            'editable' => $canPlan || (! $locked && $material->user_id === $viewerId),
        ];
    }
}
