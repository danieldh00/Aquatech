<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderBackorders;
use App\Domains\Webshop\Orders\OrderConfirmations;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderEditor;
use App\Domains\Webshop\Orders\OrderNoticeMail;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;

/**
 * A customer changes an open order of the own account from Mijn account (TAK-0041, part 3): add, change quantity or
 * remove while the order is open and staff allowed it. On a paid order only adding is possible; a higher quantity
 * becomes an added line with the difference, so the extra goes on an additional invoice. The company address gets a
 * notice and the order log shows "klant" as the actor.
 */
final class ChangeMyOrderController
{
    public function __invoke(ChangeOrderRequest $request, string $order, OrderEditor $editor, OrderConfirmations $confirmations, ShopSessions $sessions, CompanyProfile $company): JsonResponse
    {
        $found = OrderData::find($order);
        $user = $sessions->userOf($request);
        if ($found === null || $user === null || $found->customer_id === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        // A customer never sets a price.
        $ops = [];
        foreach ($request->ops() as $op) {
            unset($op['unit_excl_cents']);
            $ops[] = $op;
        }
        if ($found->pay_status === WebOrder::PAY_PAID) {
            $ops = $this->increasesAsAdds($found->id, $ops);
        }
        $changed = $editor->change($found->id, $ops, ['kind' => OrderEditor::CUSTOMER, 'id' => $user->id, 'name' => $user->name]);
        if (trim($changed->email) !== '') {
            $confirmations->send($changed->id, $changed->pay_status === WebOrder::PAY_PAID);
        }
        $address = $company->get()['email'];
        if (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
            Mail::to($address)->queue(new OrderNoticeMail($changed->number, 'Klant wijzigde bestelling '.$changed->number, [
                'De klant heeft bestelling '.$changed->number.' gewijzigd in Mijn account.',
                'Nieuw totaal: € '.number_format($changed->total_incl_cents / 100, 2, ',', '.').'. Zie het logboek van de bestelling voor de regels.',
            ]));
        }
        $fresh = OrderData::find($changed->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => [...OrderData::full($fresh, $fresh->lines), 'fulfilment' => app(OrderBackorders::class)->forOrder($fresh)]]);
    }

    /**
     * On a paid order a quantity going up is the same as adding the difference; going down stays a `qty` operation, which
     * the editor refuses for a paid order.
     *
     * @param  list<array{op: string, line_id?: string, code?: string, qty?: int, unit_excl_cents?: int|null}>  $ops
     * @return list<array{op: string, line_id?: string, code?: string, qty?: int, unit_excl_cents?: int|null}>
     */
    private function increasesAsAdds(string $orderId, array $ops): array
    {
        $lines = WebOrderLine::query()->select(['id', 'code', 'qty'])->where('web_order_id', $orderId)->get()->keyBy('id');
        $result = [];
        foreach ($ops as $op) {
            $line = $op['op'] === 'qty' ? $lines->get($op['line_id'] ?? '') : null;
            $wanted = $op['qty'] ?? 0;
            if ($line !== null && $wanted > $line->qty) {
                $result[] = ['op' => 'add', 'code' => $line->code, 'qty' => $wanted - $line->qty];

                continue;
            }
            $result[] = $op;
        }

        return $result;
    }
}
