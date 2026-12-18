<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Settings\CompanyProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * A customer changes an open order of the own account (TAK-0041, part 3): the editor decides what is allowed, the
 * customer never sets a price, and a real change sends the customer a new confirmation and the company a notice. Shared by
 * the shop API (ChangeMyOrderController) and the shop form in Laravel (Melding: TAK-0176). Access is checked by the caller.
 */
final class CustomerOrderChanges
{
    public function __construct(
        private readonly OrderEditor $editor,
        private readonly OrderConfirmations $confirmations,
        private readonly CompanyProfile $company,
    ) {}

    /**
     * Applies the changes as the customer.
     *
     * @param  list<array{op: string, line_id?: string, code?: string, qty?: int, unit_excl_cents?: int|null}>  $ops  The changes (add, qty, remove); a price in them is ignored.
     * @return WebOrder The order after the change.
     *
     * @throws OrderRefused
     */
    public function apply(WebOrder $order, User $user, array $ops): WebOrder
    {
        $clean = [];
        foreach ($ops as $op) {
            unset($op['unit_excl_cents']);
            $clean[] = $op;
        }
        $logged = DB::table('web_order_changes')->where('tenant_id', $order->tenant_id)->where('web_order_id', $order->id)->count();
        $changed = $this->editor->change($order->id, $clean, ['kind' => OrderEditor::CUSTOMER, 'id' => $user->id, 'name' => $user->name]);
        // A repeated request changes nothing: no second mail.
        if (DB::table('web_order_changes')->where('tenant_id', $order->tenant_id)->where('web_order_id', $order->id)->count() === $logged) {
            return $changed;
        }
        if (trim($changed->email) !== '') {
            $this->confirmations->send($changed->id, $changed->pay_status === WebOrder::PAY_PAID);
        }
        $address = $this->company->get()['email'];
        if (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
            Mail::to($address)->queue(new OrderNoticeMail($changed->number, 'Klant wijzigde bestelling '.$changed->number, [
                'De klant heeft bestelling '.$changed->number.' gewijzigd in Mijn account.',
                'Nieuw totaal: € '.number_format($changed->total_incl_cents / 100, 2, ',', '.').'. Zie het logboek van de bestelling voor de regels.',
            ]));
        }

        return $changed;
    }
}
