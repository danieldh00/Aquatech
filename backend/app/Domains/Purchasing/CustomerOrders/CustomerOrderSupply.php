<?php

namespace App\Domains\Purchasing\CustomerOrders;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Purchasing\Ids;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrders;
use App\Domains\Purchasing\PurchasingConflict;
use App\Domains\Purchasing\PurchasingText;
use App\Domains\Settings\CompanyProfile;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase orders for a customer order (Melding: TAK-0022, ADR 0128). For the lines of a web order whose article the
 * supplier delivers ("Laten leveren door leverancier") one concept per preferred supplier is prepared, with the
 * address of the customer (our warehouse when the customer picks the order up). Nothing goes to the supplier without a
 * click: sending is `PurchaseOrderMailer`.
 *
 * @phpstan-import-type Address from DeliveryAddress
 */
final class CustomerOrderSupply
{
    public function __construct(
        private readonly CustomerOrderSource $source,
        private readonly PurchasePrices $articles,
        private readonly PurchaseOrders $orders,
        private readonly CompanyProfile $profile,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * Prepares the concepts. An order that already exists for a supplier stays as it is; a line without a supplier is
     * reported.
     *
     * @return array{created: list<string>, existing: list<string>, skipped: list<array{code: string, name: string, reason: string}>}
     */
    public function generate(string $webOrderId, ?string $actorId): array
    {
        $result = ['created' => [], 'existing' => [], 'skipped' => []];
        $order = $this->source->find($webOrderId);
        if ($order === null) {
            throw new PurchasingConflict('not_found', PurchasingText::get('customer_order.missing'));
        }
        if ($order['cancelled']) {
            throw new PurchasingConflict('cancelled', PurchasingText::get('customer_order.cancelled'));
        }
        $flagged = array_flip($this->articles->supplierDeliversAmong(array_map(static fn (array $line): string => $line['article_id'], $order['lines'])));
        if ($flagged === []) {
            return $result;
        }
        $links = $this->articles->supplierLinks(array_keys($flagged));
        /** @var array<string, array<string, int>> $bySupplier supplier id to article id to base units */
        $bySupplier = [];
        foreach ($order['lines'] as $line) {
            if (! isset($flagged[$line['article_id']])) {
                continue;
            }
            // Links come with the preferred supplier first.
            $supplierId = $links[$line['article_id']][0]['supplier_id'] ?? null;
            if ($supplierId === null) {
                $result['skipped'][] = ['code' => $line['code'], 'name' => $line['name'], 'reason' => PurchasingText::get('customer_order.no_supplier')];

                continue;
            }
            $bySupplier[$supplierId][$line['article_id']] = ($bySupplier[$supplierId][$line['article_id']] ?? 0) + $line['open_units'];
        }
        if ($bySupplier === []) {
            return $result;
        }
        $kind = $order['pickup'] ? PurchaseOrder::TO_WAREHOUSE : PurchaseOrder::TO_CUSTOMER;
        $address = $order['pickup'] ? DeliveryAddress::warehouse($this->profile->get()) : $order['address'];

        foreach ($bySupplier as $supplierId => $units) {
            try {
                [$number, $created] = DB::transaction(function () use ($order, $supplierId, $units, $kind, $address, $actorId): array {
                    // One at a time per customer order: the placed-event and a click on "Klaarzetten" never make two.
                    DB::select('select pg_advisory_xact_lock(hashtext(?))', ['purchase-orders:web-order:'.$this->tenancy->id().':'.$order['id']]);
                    $existing = PurchaseOrder::query()->where('web_order_id', $order['id'])->where('supplier_id', $supplierId)
                        ->where('status', '<>', PurchaseOrder::CANCELLED)->value('number');
                    if (is_string($existing)) {
                        return [$existing, false];
                    }
                    $lines = [];
                    foreach ($units as $articleId => $quantity) {
                        $lines[] = ['article_id' => $articleId, 'quantity' => (string) $quantity, 'unit_cost_cents' => null, 'supplier_sku' => ''];
                    }
                    $purchaseOrder = $this->orders->create([
                        'supplier_id' => $supplierId, 'expected_on' => null, 'supplier_reference' => '',
                        'notes' => PurchasingText::get('customer_order.notes', ['number' => $order['number']]), 'lines' => $lines,
                    ], $actorId, PurchaseOrder::CUSTOMER_ORDER);
                    $purchaseOrder->forceFill(['web_order_id' => $order['id'], 'delivery_kind' => $kind, 'delivery_to' => $address])->save();

                    return [$purchaseOrder->number, true];
                });
                $result[$created ? 'created' : 'existing'][] = $number;
            } catch (ValidationException $error) {
                // An archived supplier or article: the line stays for a manual order.
                foreach (array_keys($units) as $articleId) {
                    $line = $this->lineOf($order['lines'], $articleId);
                    $result['skipped'][] = ['code' => $line['code'], 'name' => $line['name'], 'reason' => $error->validator->errors()->first()];
                }
            }
        }

        return $result;
    }

    /**
     * Changes where a concept for a customer order is delivered. The warehouse address comes from the company profile;
     * a customer who picks the order up can only be served via the warehouse.
     *
     * @param  array<string, mixed>  $address
     */
    public function setDelivery(PurchaseOrder $order, string $kind, array $address): PurchaseOrder
    {
        if ($order->web_order_id === null) {
            throw new PurchasingConflict('not_customer_order', PurchasingText::get('customer_order.not_customer_order'));
        }
        if (! DeliveryAddress::validKind($kind)) {
            throw ValidationException::withMessages(['delivery.kind' => [PurchasingText::get('customer_order.delivery_kind')]]);
        }
        $to = $kind === PurchaseOrder::TO_WAREHOUSE ? DeliveryAddress::warehouse($this->profile->get()) : DeliveryAddress::clean($address);

        return DB::transaction(function () use ($order, $kind, $to): PurchaseOrder {
            $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== PurchaseOrder::CONCEPT) {
                throw new PurchasingConflict('status', PurchasingText::get('only_concept_change'));
            }
            $locked->forceFill(['delivery_kind' => $kind, 'delivery_to' => $to])->save();

            return $locked;
        });
    }

    /**
     * The orders for customer orders, newest first, optionally of one customer order; with the order number of the
     * customer order.
     *
     * @return list<array{order: PurchaseOrder, web_order_number: string}>
     */
    public function list(?string $webOrderId, int $limit = 200): array
    {
        $query = PurchaseOrder::query()->whereNotNull('web_order_id')->where('status', '<>', PurchaseOrder::CANCELLED)
            ->orderByDesc('created_at')->orderByDesc('number')->limit($limit);
        if ($webOrderId !== null) {
            $query->where('web_order_id', $webOrderId);
        }
        $orders = $query->get();
        $numbers = $this->source->numbers(Ids::list($orders->pluck('web_order_id')));

        return array_values($orders->map(static fn (PurchaseOrder $order): array => ['order' => $order, 'web_order_number' => $numbers[(string) $order->web_order_id] ?? ''])->all());
    }

    /**
     * @param  list<array{article_id: string, code: string, name: string, open_units: int}>  $lines
     * @return array{code: string, name: string}
     */
    private function lineOf(array $lines, string $articleId): array
    {
        foreach ($lines as $line) {
            if ($line['article_id'] === $articleId) {
                return ['code' => $line['code'], 'name' => $line['name']];
            }
        }

        return ['code' => '', 'name' => ''];
    }
}
