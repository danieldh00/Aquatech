<?php

namespace App\Domains\Purchasing;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Automatic purchase proposals (ADR 0035): per preferred supplier at most one concept with origin `voorstel`, kept in
 * line with the purchase proposal. Nothing is ever ordered without approval. A proposal changed by hand becomes manual
 * and is left alone. Dismissed articles stay out until their real stock is back at the minimum or they are restored.
 */
final class AutoProposals
{
    /** At most this many orders per approval. */
    public const int MAX_APPROVE = 100;

    public function __construct(
        private readonly ReorderProposal $proposal,
        private readonly PurchaseOrders $orders,
    ) {}

    /**
     * Brings the proposal orders in line with the current purchase proposal.
     *
     * @return array{created: int, updated: int, removed: int, skipped: int, dismissed_skipped: int}
     */
    public function refresh(?string $actorId): array
    {
        return DB::transaction(function () use ($actorId): array {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['purchase-proposals']);
            $outcome = ['created' => 0, 'updated' => 0, 'removed' => 0, 'skipped' => 0, 'dismissed_skipped' => 0];

            $dismissedIds = ProposalDismissal::query()->pluck('article_id')->map(fn (mixed $id): string => (string) $id)->all();
            $lapsed = $this->proposal->recovered($dismissedIds);
            if ($lapsed !== []) {
                ProposalDismissal::query()->whereIn('article_id', $lapsed)->delete();
            }
            $dismissed = array_flip(array_diff($dismissedIds, $lapsed));

            $bySupplier = [];
            foreach ($this->proposal->items(excludeProposals: true) as $item) {
                if (isset($dismissed[$item['article_id']])) {
                    $outcome['dismissed_skipped']++;

                    continue;
                }
                if ($item['supplier_id'] === null) {
                    $outcome['skipped']++;

                    continue;
                }
                $bySupplier[$item['supplier_id']][] = [
                    'article_id' => $item['article_id'],
                    'quantity' => Quantity::format($item['order_units']),
                    'unit_cost_cents' => $item['unit_cost_cents'],
                    'supplier_sku' => '',
                ];
            }

            // First check every supplier, then write: a supplier whose lines do not check out (only with a change at
            // the same moment, or an archived supplier) skips this round.
            $plans = [];
            foreach ($bySupplier as $supplierId => $lines) {
                try {
                    $plans[(string) $supplierId] = $this->orders->prepareLines((string) $supplierId, $lines);
                } catch (ValidationException) {
                    $outcome['skipped'] += count($lines);
                }
            }

            $existing = [];
            foreach (PurchaseOrder::query()->where('status', PurchaseOrder::CONCEPT)->where('origin', PurchaseOrder::PROPOSAL)->orderBy('created_at')->get() as $order) {
                if (isset($existing[$order->supplier_id]) || ! isset($plans[$order->supplier_id])) {
                    $order->delete();
                    $outcome['removed']++;

                    continue;
                }
                $existing[$order->supplier_id] = $order;
            }

            foreach ($plans as $supplierId => $rows) {
                $order = $existing[$supplierId] ?? null;
                if ($order === null) {
                    $order = PurchaseOrder::query()->create([
                        'number' => $this->orders->nextNumber(),
                        'supplier_id' => $supplierId,
                        'status' => PurchaseOrder::CONCEPT,
                        'origin' => PurchaseOrder::PROPOSAL,
                        'notes' => PurchasingText::get('proposal_note'),
                        'created_by' => $actorId,
                    ]);
                    $this->orders->writeLines($order, $rows);
                    $outcome['created']++;

                    continue;
                }
                if (! $this->sameLines($order, $rows)) {
                    $this->orders->writeLines($order, $rows);
                    $outcome['updated']++;
                }
            }

            return $outcome;
        });
    }

    /**
     * Approves proposal orders: every order is placed, each on its own.
     *
     * @param  list<string>  $ids
     * @return array{placed: list<array{id: string, number: string}>, failed: list<array{id: string, message: string}>}
     */
    public function approve(array $ids): array
    {
        $placed = [];
        $failed = [];
        foreach ($ids as $id) {
            $order = PurchaseOrder::query()->find($id);
            if (! $order instanceof PurchaseOrder) {
                $failed[] = ['id' => $id, 'message' => PurchasingText::get('order_missing')];

                continue;
            }
            try {
                $order = $this->orders->place($order);
                $placed[] = ['id' => $order->id, 'number' => $order->number];
            } catch (PurchasingConflict $conflict) {
                $failed[] = ['id' => $id, 'message' => $conflict->getMessage()];
            }
        }

        return ['placed' => $placed, 'failed' => $failed];
    }

    /**
     * Takes articles (or, without ids, every line) out of a proposal and remembers the dismissal, so the refresh does
     * not put them back. A proposal without lines disappears; then null comes back.
     *
     * @param  list<string>|null  $articleIds
     */
    public function dismiss(PurchaseOrder $order, ?array $articleIds): ?PurchaseOrder
    {
        return DB::transaction(function () use ($order, $articleIds): ?PurchaseOrder {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->status !== PurchaseOrder::CONCEPT || $order->origin !== PurchaseOrder::PROPOSAL) {
                throw new PurchasingConflict('status', PurchasingText::get('not_a_proposal'));
            }
            $onOrder = PurchaseOrderLine::query()->where('order_id', $order->id)->pluck('article_id')->map(fn (mixed $id): string => (string) $id)->all();
            if ($articleIds !== null && array_diff($articleIds, $onOrder) !== []) {
                throw ValidationException::withMessages(['article_ids' => [PurchasingText::get('article_not_on_proposal')]]);
            }
            $targets = $articleIds ?? $onOrder;
            $now = now();
            foreach ($targets as $articleId) {
                ProposalDismissal::query()->updateOrCreate(['article_id' => $articleId], ['dismissed_at' => $now]);
            }
            if (count(array_unique($targets)) >= count($onOrder)) {
                $order->delete();

                return null;
            }
            PurchaseOrderLine::query()->where('order_id', $order->id)->whereIn('article_id', $targets)->delete();
            $order->touch();

            return $order;
        });
    }

    /**
     * Removes dismissals: the articles come back with the next refresh. Returns the number removed.
     *
     * @param  list<string>  $articleIds
     */
    public function restore(array $articleIds): int
    {
        return ProposalDismissal::query()->whereIn('article_id', $articleIds)->delete();
    }

    /**
     * Whether the order already has exactly these lines, in this order.
     *
     * @param  list<array{article_id: string, code: string, name: string, unit: string, supplier_sku: string, quantity: string, unit_cost_cents: int|null}>  $rows
     */
    private function sameLines(PurchaseOrder $order, array $rows): bool
    {
        $current = PurchaseOrderLine::query()->where('order_id', $order->id)->orderBy('position')->get();
        if ($current->count() !== count($rows)) {
            return false;
        }
        foreach ($current->values() as $index => $line) {
            $row = $rows[$index];
            if ($line->article_id !== $row['article_id'] || $line->quantityUnits() !== Quantity::toUnits($row['quantity'])
                || $line->unit_cost_cents !== $row['unit_cost_cents'] || $line->code !== $row['code'] || $line->name !== $row['name']
                || $line->unit !== $row['unit'] || $line->supplier_sku !== $row['supplier_sku']) {
                return false;
            }
        }

        return true;
    }
}
