<?php

namespace App\Domains\Webshop\Returns;

use App\Domains\Webshop\Orders\WebOrderLine;

/**
 * Returns as JSON: explicit fields only. Name, code and unit of a line come from the order line.
 */
final class ReturnData
{
    /**
     * @return array<string, mixed>
     */
    public static function of(WebReturn $return): array
    {
        $orderLines = WebOrderLine::query()->select(['id', 'code', 'name', 'unit'])->whereIn('id', $return->lines->pluck('web_order_line_id')->all())->get()->keyBy('id');
        $lines = [];
        foreach ($return->lines as $line) {
            $orderLine = $orderLines->get($line->web_order_line_id);
            $lines[] = [
                'line_id' => $line->web_order_line_id,
                'code' => $orderLine?->code,
                'name' => $orderLine?->name,
                'unit' => $orderLine?->unit,
                'requested_qty' => $line->requested_qty,
                'qty' => $line->qty,
            ];
        }

        return [
            'id' => $return->id,
            'order_id' => $return->web_order_id,
            'number' => $return->number,
            'status' => $return->status,
            'reason' => $return->reason,
            'note' => $return->note,
            'decision_note' => $return->decision_note,
            'restocked' => $return->restocked,
            'decided_at' => $return->decided_at?->toIso8601String(),
            'completed_at' => $return->completed_at?->toIso8601String(),
            'created_at' => $return->created_at?->toIso8601String(),
            'can_withdraw' => $return->status === WebReturn::REQUESTED && $return->entered_by_name === null,
            'lines' => $lines,
        ];
    }

    /**
     * For staff: also which employee entered it (null when the customer asked); never shown in the shop.
     *
     * @return array<string, mixed>
     */
    public static function forStaff(WebReturn $return): array
    {
        return [...self::of($return), 'entered_by' => $return->entered_by_name];
    }

    /**
     * The returns of an order, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function ofOrder(string $orderId): array
    {
        return array_map(self::of(...), self::records($orderId));
    }

    /**
     * The same for staff, with who entered each return.
     *
     * @return list<array<string, mixed>>
     */
    public static function ofOrderForStaff(string $orderId): array
    {
        return array_map(self::forStaff(...), self::records($orderId));
    }

    /**
     * @return list<WebReturn>
     */
    private static function records(string $orderId): array
    {
        $returns = WebReturn::query()->select(WebReturn::COLUMNS)->where('web_order_id', $orderId)->orderBy('created_at')
            ->with(['lines' => fn ($query) => $query->select(WebReturnLine::COLUMNS)])->get();

        return array_values($returns->all());
    }
}
