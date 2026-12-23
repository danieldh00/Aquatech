<?php

namespace App\Domains\Webshop\Returns;

use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\Shipments;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Refunds\Refunds;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Returns of webshop orders (ADR 0057, 0173). A private customer asks within the cooling-off period after receipt; what
 * can go back per order line is what was shipped minus what is already in a return (a refused return counts too:
 * refused lines cannot be asked again). A business order has no self-service: only staff enter a return for it, and
 * staff may do so for every order, also after the period. Staff approve all or part, or refuse; completing books the goods back on stock (optional), can
 * refund online money in the same step, and tells Facturen through WebReturnCompleted.
 */
final class Returns
{
    /** Transitions as in the old shop: asked -> approved, refused or withdrawn; approved -> completed. */
    private const array TRANSITIONS = [
        WebReturn::REQUESTED => [WebReturn::APPROVED, WebReturn::REFUSED, WebReturn::WITHDRAWN],
        WebReturn::APPROVED => [WebReturn::COMPLETED],
    ];

    public function __construct(
        private readonly ReturnStock $stock,
        private readonly Refunds $refunds,
        private readonly AuditLog $audit,
        private readonly ReturnMails $mails,
        private readonly OrderReceipt $receipt,
        private readonly ReturnOptions $options,
    ) {}

    /**
     * Whether the buyer of this order may ask a return in the shop: never for a business order, also not when a private
     * account ordered with "Ik bestel zakelijk, zonder bedenktijd" (Melding: TAK-0370).
     */
    public static function selfService(WebOrder $order): bool
    {
        return $order->customer_group !== Buyer::BUSINESS && ! $order->ordered_as_business;
    }

    /**
     * Can this order get a return now, until when, and how many pieces per line.
     *
     * @return array{shipped: bool, open: bool, until: ?string, days: int, lines: list<array{line_id: string, code: string, name: string, unit: string, shipped: int, returnable: int}>}
     */
    public function eligibility(WebOrder $order): array
    {
        $until = $order->status === WebOrder::CANCELLED || ! self::selfService($order) ? null : $this->receipt->coolingOffUntil($order->id);
        if ($until === null) {
            return ['shipped' => false, 'open' => false, 'until' => null, 'days' => $this->options->coolingOffDays(), 'lines' => []];
        }
        $open = now()->lessThanOrEqualTo($until);

        return ['shipped' => true, 'open' => $open, 'until' => $until->toIso8601String(), 'days' => $this->options->coolingOffDays(), 'lines' => $open ? $this->returnable($order, $this->usedPerLine($order->id)) : []];
    }

    /**
     * What staff can enter a return for: every shipped piece that is not in a running or approved return, whatever the
     * customer type and however long ago. Refused pieces can be entered again.
     *
     * @return list<array{line_id: string, code: string, name: string, unit: string, shipped: int, returnable: int}>
     */
    public function enterable(WebOrder $order): array
    {
        return $order->status === WebOrder::CANCELLED ? [] : $this->returnable($order, $this->takenPerLine($order->id));
    }

    /**
     * @param  array<string, int>  $used  order line id => pieces that cannot go back any more
     * @return list<array{line_id: string, code: string, name: string, unit: string, shipped: int, returnable: int}>
     */
    private function returnable(WebOrder $order, array $used): array
    {
        $lines = WebOrderLine::query()->select(['id', 'code', 'name', 'unit', 'article_id'])->where('web_order_id', $order->id)->orderBy('position')->get();
        $shipped = Shipments::shippedPerLine(array_values(array_map(static fn (WebOrderLine $line): string => $line->id, $lines->all())));
        $returnable = [];
        foreach ($lines as $line) {
            $left = ($shipped[$line->id] ?? 0) - ($used[$line->id] ?? 0);
            if ($line->article_id !== null && $left > 0) {
                $returnable[] = ['line_id' => $line->id, 'code' => $line->code, 'name' => $line->name, 'unit' => $line->unit, 'shipped' => $shipped[$line->id] ?? 0, 'returnable' => $left];
            }
        }

        return $returnable;
    }

    /**
     * Pieces per order line already in a return that counts (everything except withdrawn; asked pieces, so a refused
     * part cannot be asked again).
     *
     * @return array<string, int>
     */
    private function usedPerLine(string $orderId): array
    {
        $rows = WebReturnLine::query()->join('web_returns', 'web_returns.id', '=', 'web_return_lines.web_return_id')
            ->where('web_returns.web_order_id', $orderId)->where('web_returns.status', '!=', WebReturn::WITHDRAWN)
            ->groupBy('web_return_lines.web_order_line_id')->select('web_return_lines.web_order_line_id')
            ->selectRaw('sum(web_return_lines.requested_qty) as qty')->toBase()->get();
        $used = [];
        foreach ($rows as $row) {
            /** @var object{web_order_line_id: string, qty: int|string} $row */
            $used[$row->web_order_line_id] = (int) $row->qty;
        }

        return $used;
    }

    /**
     * Pieces per order line in a return that is asked, approved or completed: the asked pieces while it waits, the
     * approved ones after that.
     *
     * @return array<string, int>
     */
    private function takenPerLine(string $orderId): array
    {
        $rows = WebReturnLine::query()->join('web_returns', 'web_returns.id', '=', 'web_return_lines.web_return_id')
            ->where('web_returns.web_order_id', $orderId)->whereIn('web_returns.status', [WebReturn::REQUESTED, WebReturn::APPROVED, WebReturn::COMPLETED])
            ->groupBy('web_return_lines.web_order_line_id')->select('web_return_lines.web_order_line_id')
            ->selectRaw('sum(web_return_lines.qty) as qty')->toBase()->get();
        $taken = [];
        foreach ($rows as $row) {
            /** @var object{web_order_line_id: string, qty: int|string} $row */
            $taken[$row->web_order_line_id] = (int) $row->qty;
        }

        return $taken;
    }

    /**
     * A return asked by the customer (through the shop). Refused for a business order, whatever the page showed.
     *
     * @param  array<string, int>  $wanted  order line id => pieces
     *
     * @throws ReturnRefused
     */
    public function request(WebOrder $order, array $wanted, string $reason, string $note): WebReturn
    {
        if (! self::selfService($order)) {
            throw new ReturnRefused(403, 'business_order');
        }

        return $this->open($order, $wanted, $reason, $note, null, function () use ($order): array {
            $eligible = $this->eligibility($order);
            if (! $eligible['shipped']) {
                throw new ReturnRefused(409, 'not_shipped');
            }
            if (! $eligible['open']) {
                throw new ReturnRefused(409, 'period_over', ['days' => $this->options->coolingOffDays()]);
            }

            return $eligible['lines'];
        });
    }

    /**
     * A return entered by an employee (Melding: TAK-0370): for every customer type and also after the period. It starts
     * as asked, so it is approved, booked back and credited like every other return.
     *
     * @param  array<string, int>  $wanted  order line id => pieces
     *
     * @throws ReturnRefused
     */
    public function enter(WebOrder $order, array $wanted, string $reason, string $note, User $actor): WebReturn
    {
        return $this->open($order, $wanted, $reason, $note, $actor, function () use ($order): array {
            if (Shipments::lastShippedAt($order->id) === null) {
                throw new ReturnRefused(409, 'not_shipped');
            }

            return $this->enterable($order);
        });
    }

    /**
     * Stores a new return under a lock on the order, after the check which pieces can go back.
     *
     * @param  array<string, int>  $wanted  order line id => pieces
     * @param  callable(): list<array{line_id: string, code: string, name: string, unit: string, shipped: int, returnable: int}>  $allowed
     *
     * @throws ReturnRefused
     */
    private function open(WebOrder $order, array $wanted, string $reason, string $note, ?User $actor, callable $allowed): WebReturn
    {
        $wanted = array_filter($wanted, static fn (int $qty): bool => $qty > 0);
        if ($wanted === []) {
            throw new ReturnRefused(422, 'no_lines');
        }

        $return = DB::transaction(function () use ($order, $wanted, $reason, $note, $actor, $allowed): WebReturn {
            WebOrder::query()->whereKey($order->id)->lockForUpdate()->value('id');
            $returnable = array_column($allowed(), 'returnable', 'line_id');
            foreach ($wanted as $lineId => $qty) {
                if (! isset($returnable[$lineId]) || $qty > $returnable[$lineId]) {
                    throw new ReturnRefused(409, 'too_many', ['line_id' => (string) $lineId, 'returnable' => $returnable[$lineId] ?? 0]);
                }
            }
            $count = WebReturn::query()->where('web_order_id', $order->id)->count();
            $return = new WebReturn;
            $return->forceFill([
                'web_order_id' => $order->id,
                'number' => $order->number.'-R'.($count + 1),
                'status' => WebReturn::REQUESTED,
                'reason' => $reason,
                'note' => mb_substr($note, 0, 1000),
                'entered_by' => $actor?->id,
                'entered_by_name' => $actor === null ? null : mb_substr($actor->name, 0, 200),
            ])->save();
            foreach ($wanted as $lineId => $qty) {
                $line = new WebReturnLine;
                $line->forceFill(['web_return_id' => $return->id, 'web_order_line_id' => (string) $lineId, 'requested_qty' => $qty, 'qty' => $qty])->save();
            }
            $this->audit->record($actor === null ? 'webshop.return_requested' : 'webshop.return_entered', $actor?->id, ['order' => $order->number, 'return' => $return->number, 'reason' => $reason]);
            // The mail "we received your return request" is for a customer who asked; staff who enter one decide on it next.
            if ($actor === null) {
                $returnId = $return->id;
                DB::afterCommit(fn () => $this->mails->send($returnId));
            }

            return $return;
        });

        return $this->fresh($return->id);
    }

    /**
     * The customer withdraws a return that is still asked.
     *
     * @throws ReturnRefused
     */
    public function withdraw(WebOrder $order, string $returnId): WebReturn
    {
        return $this->move($returnId, WebReturn::WITHDRAWN, null, static function (): void {}, function (WebReturn $return) use ($order): void {
            if ($return->web_order_id !== $order->id) {
                throw new ReturnRefused(404, 'return_not_found');
            }
            // What an employee entered was agreed with the customer: only staff change it.
            if ($return->entered_by_name !== null) {
                throw new ReturnRefused(409, 'entered_by_staff');
            }
        });
    }

    /**
     * Staff approve (all, or the pieces given per line) or refuse a return. A refusal and a partial approval need a note
     * for the customer.
     *
     * @param  array<string, int>|null  $approved  order line id => pieces approved; null = everything asked
     *
     * @throws ReturnRefused
     */
    public function decide(string $returnId, bool $approve, string $note, ?array $approved, User $actor): WebReturn
    {
        $note = trim(mb_substr($note, 0, 1000));

        return $this->move($returnId, $approve ? WebReturn::APPROVED : WebReturn::REFUSED, $actor, function (WebReturn $return) use ($approve, $note, $approved, $actor): void {
            $partial = false;
            if ($approve && $approved !== null) {
                $total = 0;
                foreach ($return->lines as $line) {
                    $qty = $approved[$line->web_order_line_id] ?? $line->requested_qty;
                    if ($qty < 0 || $qty > $line->requested_qty) {
                        throw new ReturnRefused(422, 'approved_invalid', ['line_id' => $line->web_order_line_id]);
                    }
                    $partial = $partial || $qty < $line->requested_qty;
                    $total += $qty;
                }
                foreach (array_keys($approved) as $lineId) {
                    if (! $return->lines->contains('web_order_line_id', (string) $lineId)) {
                        throw new ReturnRefused(422, 'approved_invalid', ['line_id' => (string) $lineId]);
                    }
                }
                if ($total === 0) {
                    throw new ReturnRefused(422, 'approved_nothing');
                }
            }
            if ((! $approve || $partial) && $note === '') {
                throw new ReturnRefused(422, 'note_required');
            }
            if ($approve && $approved !== null) {
                foreach ($return->lines as $line) {
                    $line->forceFill(['qty' => $approved[$line->web_order_line_id] ?? $line->requested_qty])->save();
                }
            }
            $return->forceFill(['decision_note' => $note, 'decided_by' => $actor->id, 'decided_at' => now()]);
            if ($approve) {
                $returnId = $return->id;
                $orderId = $return->web_order_id;
                DB::afterCommit(fn () => WebReturnApproved::dispatch($returnId, $orderId));
            }
        });
    }

    /**
     * Completes an approved return: the goods are in. Books them back on stock when asked, and refunds the given amount
     * of the online payment in the same transaction (the refund itself goes to the provider after the commit).
     *
     * @throws ReturnRefused
     */
    public function complete(string $returnId, bool $restock, int $refundCents, User $actor): WebReturn
    {
        $completed = $this->move($returnId, WebReturn::COMPLETED, $actor, function (WebReturn $return) use ($restock, $refundCents, $actor): void {
            $return->forceFill(['restocked' => $restock, 'completed_by' => $actor->id, 'completed_at' => now()]);
            if ($restock) {
                $pieces = [];
                $orderLines = WebOrderLine::query()->select(['id', 'article_id', 'stock_per'])->whereIn('id', $return->lines->pluck('web_order_line_id')->all())->get()->keyBy('id');
                foreach ($return->lines as $line) {
                    $orderLine = $orderLines->get($line->web_order_line_id);
                    if ($orderLine !== null && $orderLine->article_id !== null && $line->qty > 0) {
                        $pieces[$orderLine->article_id] = ($pieces[$orderLine->article_id] ?? 0) + $line->qty * $orderLine->stock_per;
                    }
                }
                $skipped = $this->stock->restock($return->number, $pieces, $actor);
                if ($skipped !== []) {
                    // Articles that cannot hold stock any more (archived or gone) are left out; the beheerder sees it in the audit log.
                    $this->audit->record('webshop.return_restock_skipped', $actor->id, ['return' => $return->number, 'articles' => count($skipped)]);
                }
            }
            if ($refundCents > 0) {
                $order = WebOrder::query()->select(['id', 'tenant_id', 'number'])->findOrFail($return->web_order_id);
                $this->refunds->request($order, $refundCents, $return->id, 'Retour '.$return->number, $actor);
            }
            $returnId = $return->id;
            $orderId = $return->web_order_id;
            DB::afterCommit(fn () => WebReturnCompleted::dispatch($returnId, $orderId));
        });

        return $completed;
    }

    /**
     * What a completed return would refund: the approved pieces at their price incl. VAT, plus the shipping costs when
     * a private customer sends the whole order back. Never more than the online payment still holds.
     */
    public function suggestedRefund(WebReturn $return, WebOrder $order): int
    {
        $refundable = $this->refunds->refundable($order);
        if ($refundable === 0 || ! in_array($return->status, [WebReturn::REQUESTED, WebReturn::APPROVED], true)) {
            return 0;
        }
        $orderLines = WebOrderLine::query()->select(['id', 'qty', 'line_incl_cents'])->where('web_order_id', $order->id)->get()->keyBy('id');
        $cents = 0;
        foreach ($return->lines as $line) {
            $orderLine = $orderLines->get($line->web_order_line_id);
            if ($orderLine !== null && $orderLine->qty > 0) {
                $cents += intdiv($orderLine->line_incl_cents * $line->qty + intdiv($orderLine->qty, 2), $orderLine->qty);
            }
        }
        $ordered = [];
        foreach ($orderLines as $orderLine) {
            $ordered[$orderLine->id] = $orderLine->qty;
        }
        if ($order->customer_group !== Buyer::BUSINESS && $this->wholeOrderBack($return, $ordered)) {
            $cents += $order->shipping_excl_cents + $order->shipping_vat_cents;
        }

        return min($cents, $refundable);
    }

    /**
     * True when this return, with the approved and completed returns before it, brings every ordered piece back.
     *
     * @param  array<string, int>  $ordered  order line id => pieces ordered
     */
    private function wholeOrderBack(WebReturn $return, array $ordered): bool
    {
        $back = [];
        $rows = WebReturnLine::query()->join('web_returns', 'web_returns.id', '=', 'web_return_lines.web_return_id')
            ->where('web_returns.web_order_id', $return->web_order_id)->where('web_returns.id', '!=', $return->id)
            ->whereIn('web_returns.status', [WebReturn::APPROVED, WebReturn::COMPLETED])
            ->select(['web_return_lines.web_order_line_id', 'web_return_lines.qty'])->toBase()->get();
        foreach ($rows as $row) {
            /** @var object{web_order_line_id: string, qty: int|string} $row */
            $back[$row->web_order_line_id] = ($back[$row->web_order_line_id] ?? 0) + (int) $row->qty;
        }
        foreach ($return->lines as $line) {
            $back[$line->web_order_line_id] = ($back[$line->web_order_line_id] ?? 0) + $line->qty;
        }
        foreach ($ordered as $lineId => $qty) {
            if (($back[$lineId] ?? 0) < $qty) {
                return false;
            }
        }

        return true;
    }

    /**
     * Moves a return to a next status under a lock. `guard` (who may see it) runs first, then the status check, then
     * `change`, which may refuse or fill in more fields before it is saved.
     *
     * @param  callable(WebReturn): void  $change
     * @param  (callable(WebReturn): void)|null  $guard
     *
     * @throws ReturnRefused
     */
    private function move(string $returnId, string $status, ?User $actor, callable $change, ?callable $guard = null): WebReturn
    {
        $return = DB::transaction(function () use ($returnId, $status, $actor, $change, $guard): WebReturn {
            $return = WebReturn::query()->select(['tenant_id', ...WebReturn::COLUMNS])->lockForUpdate()->find($returnId)
                ?? throw new ReturnRefused(404, 'return_not_found');
            if ($guard !== null) {
                $guard($return);
            }
            if (! in_array($status, self::TRANSITIONS[$return->status] ?? [], true)) {
                throw new ReturnRefused(409, 'wrong_status', ['status' => $return->status]);
            }
            $return->load(['lines' => fn ($query) => $query->select(WebReturnLine::COLUMNS)]);
            $change($return);
            $return->forceFill(['status' => $status])->save();
            $this->audit->record('webshop.return_'.$status, $actor?->id, ['return' => $return->number]);
            // The completion mail waits for the credit note, so it can name it (as the old shop did): it goes from
            // the queued CreditCompletedWebReturn once the credit is made or not needed.
            if ($status !== WebReturn::WITHDRAWN && $status !== WebReturn::COMPLETED) {
                $returnId = $return->id;
                DB::afterCommit(fn () => $this->mails->send($returnId));
            }

            return $return;
        });

        return $this->fresh($return->id);
    }

    private function fresh(string $returnId): WebReturn
    {
        return WebReturn::query()->select(WebReturn::COLUMNS)->with(['lines' => fn ($query) => $query->select(WebReturnLine::COLUMNS)])->findOrFail($returnId);
    }
}
