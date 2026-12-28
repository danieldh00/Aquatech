<?php

namespace App\Domains\Orderpick;

use App\Domains\Webshop\SalesShipments\GoOrderLabels;
use Illuminate\Container\Attributes\Bind;

/**
 * The GO! Express label of an order, as the orderpick app needs it (TAK-0042). After "Picken afronden" the picker asks
 * for a proposal of the colli, registers the shipment with GO! and prints the label; the sales shipment and the transport
 * order behind it (TAK-0034, TAK-0035) are made by the implementation, so Orderpick never touches those tables.
 */
#[Bind(GoOrderLabels::class)]
interface GoLabels
{
    /** Whether this order goes with a GO! label: not a pickup, not own transport, and the GO! link is ready. */
    public function available(PickOrder $order): bool;

    /**
     * The state of the GO! booking of an order: not registered yet, or the waybill, the status and whether a label is stored.
     *
     * @return array<string, mixed>
     */
    public function state(PickOrder $order): array;

    /**
     * Makes the sales shipment and the transport order when they are missing and proposes the colli for the picked pieces.
     *
     * @param  array<string, int>  $quantities  picked pieces per order line id
     * @return array<string, mixed>
     *
     * @throws ShipmentRefused
     */
    public function prepare(PickOrder $order, array $quantities, string $actorId): array;

    /**
     * Registers the picked pieces with GO! (colli as checked on screen). Repeating it after a success changes nothing.
     *
     * @param  list<array<string, mixed>>  $units
     * @return array<string, mixed>
     *
     * @throws ShipmentRefused
     */
    public function register(PickOrder $order, array $units, bool $confirmOversize, bool $confirmPending, string $actorId): array;

    /**
     * Before a next delivery begins: a waybill that was registered after the last shipment left (also from the pc) is written on
     * that shipment, so it is never taken for the next one. Not when the next shipment carries that waybill itself.
     */
    public function settle(PickOrder $order, ?string $nextTrackingCode = null): void;

    /** The stored label PDF, or null when there is none (yet). */
    public function label(PickOrder $order): ?string;
}
