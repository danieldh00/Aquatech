<?php

namespace App\Domains\Webshop;

use App\Domains\Klanten\PersonData\GuestDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\SalesShipments\SalesShipment;
use App\Domains\Webshop\StockAlerts\StockAlert;
use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the webshop holds of a guest without customer card under the AVG (Melding: TAK-0334): the orders placed as a
 * guest (no customer id) found by e-mail address, with their packing slips, labels, returns, sales shipments and
 * stock alerts. Same anonymising as for a customer (WebshopPersonData); an order that has not been shipped or
 * cancelled blocks erasing. Also the base of the retention of old guest orders (`retention()`).
 */
final class GuestOrderData implements GuestDataSource
{
    public function sheets(string $email): array
    {
        $alerts = [];
        foreach ($this->alerts($email)->orderBy('created_at')->limit(2000)->get(['id', 'email', 'created_at']) as $alert) {
            $alerts[] = [$alert->email, $alert->created_at->toIso8601String()];
        }

        return [
            new PersonSheet('Gastbestellingen', ['Nummer', 'Status', 'Besteld op', 'Naam', 'E-mailadres', 'Telefoon', 'Afleveradres', 'Factuuradres', 'Contactpersoon', 'Uw referentie', 'Opmerking', 'E-mail voor bewijs dropshipping', 'Totaal (EUR)', 'Btw-nummer', 'Interne notitie', 'Oorspronkelijk bericht', 'Toelichting bij retouren'], WebshopPersonData::orderRows($this->orders($email))),
            new PersonSheet('Gastleveringen', ['Nummer', 'Status', 'Afleveradres', 'Contactpersoon', 'Telefoon', 'Gepland op'], WebshopPersonData::shipmentRows($this->shipments($this->orders($email)))),
            new PersonSheet('Gastvoorraadmeldingen', ['E-mailadres', 'Aangemeld op'], $alerts),
        ];
    }

    public function blockers(string $email): array
    {
        $numbers = PersonScrub::strings($this->orders($email)->unfinished()->orderBy('number')->pluck('number')->all());

        return $numbers === [] ? [] : ['Webshopbestelling nog niet verzonden of geannuleerd: '.implode(', ', $numbers)];
    }

    public function anonymize(string $email): array
    {
        $counts = WebshopPersonData::scrubOrders(fn (): Builder => $this->orders($email), fn (): Builder => $this->shipments($this->orders($email)));
        $counts['shop_stock_alerts'] = PersonScrub::count($this->alerts($email)->delete());

        return $counts;
    }

    /**
     * The guest orders that are past the retention period: shipped, cancelled or done by a work order, placed `$days` days ago or more, not
     * anonymised yet. An order whose work order still has to be carried out waits, also when the order itself was shipped: that work
     * order holds the same address and is only found through the order.
     *
     * @return Builder<WebOrder>
     */
    public function retention(int $days): Builder
    {
        return $this->guestOrders()->finished()->where('email', '!=', PersonScrub::EMAIL)
            ->where('created_at', '<', now()->subDays($days))
            ->whereNotIn('id', WorkOrder::query()->select('web_order_id')->whereNotNull('web_order_id')->whereNull('deleted_at')->whereIn('status', WorkOrder::OPEN_STATUSES));
    }

    /**
     * Anonymises the guest orders that are past the retention period (setting `guestOrderRetentionDays`; 0 = never).
     * Final invoices stay as they are (fiscal retention); the draft invoices of these orders are scrubbed first by
     * `Invoices\GuestRetention`, which is what the daily task calls.
     *
     * @return array<string, int>
     */
    public function applyRetention(int $days): array
    {
        if ($days <= 0) {
            return [];
        }

        return DB::transaction(fn (): array => WebshopPersonData::scrubOrders(fn (): Builder => $this->retention($days), fn (): Builder => $this->shipments($this->retention($days))));
    }

    /**
     * @return Builder<WebOrder>
     */
    private function guestOrders(): Builder
    {
        return WebOrder::query()->whereNull('customer_id');
    }

    /**
     * The orders this e-mail address placed as a guest.
     *
     * @return Builder<WebOrder>
     */
    public function orders(string $email): Builder
    {
        return $this->guestOrders()->whereRaw('lower(email) = ?', [$email]);
    }

    /**
     * @param  Builder<WebOrder>  $orders
     * @return Builder<SalesShipment>
     */
    private function shipments(Builder $orders): Builder
    {
        return SalesShipment::query()->whereIn('web_order_id', $orders->select('id'));
    }

    /**
     * @return Builder<StockAlert>
     */
    private function alerts(string $email): Builder
    {
        return StockAlert::query()->whereRaw('lower(email) = ?', [$email]);
    }
}
