<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Invoices\Invoice;
use App\Domains\PriceAgreements\CustomerPrices;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\Webshop\Promo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Meerwerk on a work order (ADR 0170): an installer adds extra articles (at the price of the customer) and extra hours
 * (without a rate), sends them to the office, and the administrator approves, sends back or decides not to charge. The
 * administrator's own lines are approved at once. The reservation follows every change; an approved line goes onto
 * one invoice (WorkOrderInvoicer).
 *
 * @phpstan-type ExtraInput array{kind: string, article_id?: string|null, description?: string, quantity_hundredths: int, unit_price_cents?: int|null, client_id?: string|null}
 * @phpstan-type Decision array{id: string, quantity_hundredths?: int, unit_price_cents?: int}
 */
final class WorkOrderExtras
{
    public const int MAX_LINES = 200;

    public const string APPROVE = 'goedkeuren';

    public const string RETURN = 'terug';

    public const string NO_CHARGE = 'niet_doorberekenen';

    /** Only saves the quantity and price; the status stays. */
    public const string KEEP = 'opslaan';

    public const array DECISIONS = [self::KEEP, self::APPROVE, self::RETURN, self::NO_CHARGE];

    public function __construct(
        private readonly WorkOrderBook $book,
        private readonly WorkOrderStock $stock,
        private readonly ArticleDirectory $articles,
        private readonly CustomerPrices $prices,
        private readonly QuoteSettings $quoting,
    ) {}

    /**
     * @return list<WorkOrderExtra>
     */
    public function of(string $workOrderId): array
    {
        return array_values(WorkOrderExtra::query()->select(WorkOrderExtra::COLUMNS)->where('work_order_id', $workOrderId)->orderBy('created_at')->orderBy('id')->get()->all());
    }

    /** Whether Meerwerk still waits for the installer or the administrator. */
    public function hasOpen(string $workOrderId): bool
    {
        return WorkOrderExtra::query()->where('work_order_id', $workOrderId)->whereIn('status', WorkOrderExtra::OPEN)->exists();
    }

    /**
     * Articles for the search on the work order, with the price of its customer (excl. VAT) and the free stock.
     *
     * @return list<array{id: string, code: string, name: string, unit: string, article_price_cents: int, free: string}>
     */
    public function search(WorkOrder $workOrder, string $search, int $limit = 20): array
    {
        $ids = array_column($this->articles->stockPage($search, null, false, 1, $limit * 2)['data'], 'id');
        $found = [];
        foreach ($this->articles->orderable($ids) as $article) {
            $found[$article['id']] = $article;
        }
        $prices = $this->prices->forArticles($workOrder->customer_id, array_values($found), Promo::today());
        $free = $this->stock->free(array_keys($found));
        $rows = [];
        foreach ($ids as $id) {
            if (isset($found[$id]) && count($rows) < $limit) {
                $rows[] = ['id' => $id, 'code' => $found[$id]['code'], 'name' => $found[$id]['name'], 'unit' => $found[$id]['unit'], 'article_price_cents' => $prices[$id], 'free' => $free[$id] ?? '0'];
            }
        }

        return $rows;
    }

    /**
     * Adds a line; the same `client_id` twice gives the first line back. With `$decides` (the administrator) it is
     * approved at once.
     *
     * @param  ExtraInput  $input
     *
     * @throws WorkOrderRefused
     */
    public function add(WorkOrder $workOrder, array $input, User $actor, bool $decides): WorkOrderExtra
    {
        return DB::transaction(function () use ($workOrder, $input, $actor, $decides): WorkOrderExtra {
            $locked = $this->open($workOrder->id);
            $clientId = $input['client_id'] ?? null;
            if ($clientId !== null) {
                $existing = WorkOrderExtra::query()->select(WorkOrderExtra::COLUMNS)->where('client_id', $clientId)->first();
                if ($existing !== null) {
                    if ($existing->work_order_id !== $locked->id || $existing->created_by !== $actor->id) {
                        throw WorkOrderRefused::because('client_conflict');
                    }

                    return $existing;
                }
            }
            if (WorkOrderExtra::query()->where('work_order_id', $locked->id)->count() >= self::MAX_LINES) {
                throw WorkOrderRefused::because('too_many');
            }
            $extra = new WorkOrderExtra;
            $extra->forceFill([
                'work_order_id' => $locked->id, 'client_id' => $clientId, 'created_by' => $actor->id, 'created_by_name' => mb_substr($actor->name, 0, 200),
                'quantity_hundredths' => $input['quantity_hundredths'], 'status' => WorkOrderExtra::DRAFT,
                ...($input['kind'] === WorkOrderExtra::HOURS ? $this->hours($input['description'] ?? '') : $this->article($locked, $input['article_id'] ?? null)),
            ]);
            if ($decides) {
                $extra->unit_price_cents = $input['unit_price_cents'] ?? $extra->unit_price_cents ?? $this->quoting->get()['hourly_rate_cents'];
                $this->decided($extra, WorkOrderExtra::APPROVED, $actor);
            }
            $extra->save();
            $this->stock->sync($locked);

            return $extra;
        });
    }

    /**
     * Changes the quantity (and for hours the text) of a line that is not sent yet.
     *
     * @throws WorkOrderRefused
     */
    public function update(WorkOrder $workOrder, string $extraId, int $quantityHundredths, ?string $description): WorkOrderExtra
    {
        return DB::transaction(function () use ($workOrder, $extraId, $quantityHundredths, $description): WorkOrderExtra {
            $locked = $this->open($workOrder->id);
            $extra = $this->line($locked, $extraId);
            if ($extra->status !== WorkOrderExtra::DRAFT) {
                throw WorkOrderRefused::because('extra_sent');
            }
            $extra->quantity_hundredths = $quantityHundredths;
            if ($extra->kind === WorkOrderExtra::HOURS && $description !== null) {
                $extra->description = $this->hours($description)['description'];
            }
            $extra->save();
            $this->stock->sync($locked);

            return $extra;
        });
    }

    /**
     * Removes a line: before it is sent anyone who works on the work order, later only the administrator.
     *
     * @throws WorkOrderRefused
     */
    public function remove(WorkOrder $workOrder, string $extraId, bool $decides): void
    {
        DB::transaction(function () use ($workOrder, $extraId, $decides): void {
            $locked = $this->open($workOrder->id);
            $extra = $this->line($locked, $extraId);
            if ($extra->status !== WorkOrderExtra::DRAFT && ! $decides) {
                throw WorkOrderRefused::because('extra_sent');
            }
            self::refuseInvoiced($extra);
            $extra->delete();
            $this->stock->sync($locked);
        });
    }

    /**
     * Sends every draft line to the office.
     *
     * @return int the number of lines sent
     *
     * @throws WorkOrderRefused
     */
    public function submit(WorkOrder $workOrder): int
    {
        return DB::transaction(function () use ($workOrder): int {
            $locked = $this->open($workOrder->id);
            $sent = WorkOrderExtra::query()->where('work_order_id', $locked->id)->where('status', WorkOrderExtra::DRAFT)
                ->update(['status' => WorkOrderExtra::SENT, 'submitted_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
            if ($sent === 0) {
                throw WorkOrderRefused::because('nothing_to_send');
            }

            return $sent;
        });
    }

    /**
     * The administrator decides on lines, with the quantity and price as he set them. A decision can be changed until
     * the line is on an invoice that counts.
     *
     * @param  list<Decision>  $lines
     *
     * @throws WorkOrderRefused
     */
    public function decide(WorkOrder $workOrder, string $decision, array $lines, User $actor): void
    {
        DB::transaction(function () use ($workOrder, $decision, $lines, $actor): void {
            $locked = $this->open($workOrder->id);
            $rate = $this->quoting->get()['hourly_rate_cents'];
            foreach ($lines as $line) {
                $extra = $this->line($locked, $line['id']);
                self::refuseInvoiced($extra);
                $extra->quantity_hundredths = $line['quantity_hundredths'] ?? $extra->quantity_hundredths;
                if ($decision === self::KEEP) {
                    $extra->unit_price_cents = $line['unit_price_cents'] ?? $extra->unit_price_cents;
                } elseif ($decision === self::RETURN) {
                    // Back at the installer hours carry no rate again.
                    $extra->forceFill(['status' => WorkOrderExtra::DRAFT, 'submitted_at' => null, 'decided_at' => null, 'decided_by' => null,
                        'unit_price_cents' => $extra->kind === WorkOrderExtra::HOURS ? null : $extra->unit_price_cents]);
                } else {
                    $extra->unit_price_cents = $line['unit_price_cents'] ?? $extra->unit_price_cents ?? $rate;
                    $this->decided($extra, $decision === self::APPROVE ? WorkOrderExtra::APPROVED : WorkOrderExtra::NOT_CHARGED, $actor);
                }
                $extra->save();
            }
            $this->stock->sync($locked);
        });
    }

    /**
     * The approved lines that are on no invoice that counts, locked for this transaction.
     *
     * @return list<WorkOrderExtra>
     */
    public function unbilled(string $workOrderId): array
    {
        return array_values(WorkOrderExtra::query()->select(WorkOrderExtra::COLUMNS)->where('work_order_id', $workOrderId)->where('status', WorkOrderExtra::APPROVED)
            ->where(static fn (Builder $query): Builder => $query->whereNull('invoice_id')->orWhereIn('invoice_id', Invoice::query()->select('id')->whereNotNull('credited_at')))
            ->orderBy('created_at')->orderBy('id')->lockForUpdate()->get()->all());
    }

    /**
     * The invoices of these lines that still count: a line of a credited invoice is free again.
     *
     * @param  iterable<WorkOrderExtra>  $extras
     * @return array<string, true>
     */
    public function onInvoice(iterable $extras): array
    {
        $ids = [];
        foreach ($extras as $extra) {
            if ($extra->invoice_id !== null) {
                $ids[] = $extra->invoice_id;
            }
        }
        $counts = [];
        foreach ($ids === [] ? [] : Invoice::query()->select(['id'])->whereIn('id', $ids)->whereNull('credited_at')->get() as $invoice) {
            $counts[$invoice->id] = true;
        }

        return $counts;
    }

    private function decided(WorkOrderExtra $extra, string $status, User $actor): void
    {
        $extra->forceFill(['status' => $status, 'decided_by' => $actor->id, 'decided_at' => CarbonImmutable::now()]);
    }

    /**
     * @return array{kind: string, description: string, unit: string, vat_rate: int}
     *
     * @throws WorkOrderRefused
     */
    private function hours(string $description): array
    {
        $text = trim(mb_substr($description, 0, 500));
        if ($text === '') {
            throw WorkOrderRefused::because('extra_text');
        }

        return ['kind' => WorkOrderExtra::HOURS, 'description' => $text, 'unit' => 'uur', 'vat_rate' => $this->quoting->get()['vat_rate']];
    }

    /**
     * @return array{kind: string, article_id: string, code: string, description: string, unit: string, vat_rate: int, unit_price_cents: int}
     *
     * @throws WorkOrderRefused
     */
    private function article(WorkOrder $workOrder, ?string $articleId): array
    {
        $article = $articleId === null ? null : ($this->articles->orderable([$articleId])[0] ?? null);
        if ($article === null) {
            throw WorkOrderRefused::because('extra_article');
        }

        return [
            'kind' => WorkOrderExtra::ARTICLE, 'article_id' => $article['id'], 'code' => $article['code'], 'description' => mb_substr($article['name'], 0, 500),
            'unit' => mb_substr($article['unit'], 0, 12), 'vat_rate' => $article['vat_rate'],
            'unit_price_cents' => $this->prices->forArticles($workOrder->customer_id, [$article], Promo::today())[$article['id']],
        ];
    }

    /**
     * The work order, locked; closed when it is cancelled or its nacalculatie is final.
     *
     * @throws WorkOrderRefused
     */
    private function open(string $workOrderId): WorkOrder
    {
        $workOrder = $this->book->lock($workOrderId);
        if ($workOrder->status === WorkOrder::CANCELLED) {
            throw WorkOrderRefused::because('locked');
        }
        if (WorkOrderCostingRecord::isFinal($workOrder->id)) {
            throw WorkOrderRefused::because('costing_final');
        }

        return $workOrder;
    }

    /**
     * @throws WorkOrderRefused
     */
    private function line(WorkOrder $workOrder, string $extraId): WorkOrderExtra
    {
        return WorkOrderExtra::query()->select(WorkOrderExtra::COLUMNS)->whereKey($extraId)->where('work_order_id', $workOrder->id)->lockForUpdate()->first()
            ?? throw WorkOrderRefused::because('entry_not_found');
    }

    /**
     * @throws WorkOrderRefused
     */
    private static function refuseInvoiced(WorkOrderExtra $extra): void
    {
        if ($extra->invoice_id !== null && Invoice::query()->whereKey($extra->invoice_id)->whereNull('credited_at')->exists()) {
            throw WorkOrderRefused::because('extra_invoiced');
        }
    }
}
