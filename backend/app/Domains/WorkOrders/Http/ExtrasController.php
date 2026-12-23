<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderCostingRecord;
use App\Domains\WorkOrders\WorkOrderExtra;
use App\Domains\WorkOrders\WorkOrderExtras;
use App\Domains\WorkOrders\WorkOrderInvoicer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Meerwerk on a work order (Melding: TAK-0354, ADR 0170): the lines, adding, changing and removing them, sending them to
 * the office, and the decision of the administrator. Every change answers with the whole block. An hourly rate and
 * the amounts of hours only go to the administrator; anyone else gets the hours without a price.
 */
final class ExtrasController
{
    private const string DECIDES = 'gegevens.nacalculatie';

    public function __construct(private readonly WorkOrderExtras $extras, private readonly QuoteSettings $settings, private readonly AuditLog $audit) {}

    /**
     * GET /api/workorders/{workOrder}/extras.
     */
    public function index(Request $request, WorkOrder $workOrder): JsonResponse
    {
        return $this->block($workOrder, self::user($request));
    }

    /**
     * GET /api/workorders/{workOrder}/extras/articles?q=: articles with the price of the customer and the free stock.
     */
    public function articles(ExtraArticlesRequest $request, WorkOrder $workOrder): JsonResponse
    {
        return new JsonResponse(['data' => $this->extras->search($workOrder, $request->string('q')->toString())]);
    }

    /**
     * POST /api/workorders/{workOrder}/extras. A line of who decides is approved at once, but billed only on the button: the screen
     * adds an article with quantity 1 and the real quantity and price follow.
     */
    public function store(ExtraRequest $request, WorkOrder $workOrder): JsonResponse
    {
        $user = self::user($request);
        $extra = $this->extras->add($workOrder, $request->extraInput(), $user, $user->hasRight(self::DECIDES));
        if ($extra->wasRecentlyCreated) {
            $this->audit->record('meerwerk_toegevoegd', $user->id, ['werkorder' => $workOrder->number, 'soort' => $extra->kind, 'aantal' => $extra->quantity_hundredths / 100]);
        }

        return $this->block($workOrder, $user, $extra->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * PUT /api/workorders/{workOrder}/extras/{extra}.
     */
    public function update(ExtraRequest $request, WorkOrder $workOrder, string $extra): JsonResponse
    {
        $input = $request->extraInput();
        $this->extras->update($workOrder, $extra, $input['quantity_hundredths'], $request->has('description') ? $request->string('description')->toString() : null);

        return $this->block($workOrder, self::user($request));
    }

    /**
     * DELETE /api/workorders/{workOrder}/extras/{extra}.
     */
    public function destroy(Request $request, WorkOrder $workOrder, string $extra): JsonResponse
    {
        $user = self::user($request);
        $this->extras->remove($workOrder, $extra, $user->hasRight(self::DECIDES));
        $this->audit->record('meerwerk_verwijderd', $user->id, ['werkorder' => $workOrder->number]);

        return $this->block($workOrder, $user);
    }

    /**
     * POST /api/workorders/{workOrder}/extras/submit: "Naar kantoor sturen".
     */
    public function submit(Request $request, WorkOrder $workOrder): JsonResponse
    {
        $user = self::user($request);
        $sent = $this->extras->submit($workOrder);
        $this->audit->record('meerwerk_verstuurd', $user->id, ['werkorder' => $workOrder->number, 'regels' => $sent]);

        return $this->block($workOrder, $user);
    }

    /**
     * POST /api/workorders/{workOrder}/extras/decide. Approving on a finished or invoiced work order makes the draft invoice.
     */
    public function decide(DecideExtrasRequest $request, WorkOrder $workOrder, WorkOrderInvoicer $invoicer): JsonResponse
    {
        $user = self::user($request);
        $decision = $request->string('decision')->toString();
        $this->extras->decide($workOrder, $decision, $request->decisions(), $user);
        $this->audit->record('meerwerk_besluit', $user->id, ['werkorder' => $workOrder->number, 'besluit' => $decision, 'regels' => count($request->decisions())]);
        if ($decision !== WorkOrderExtras::KEEP) {
            $approved = $decision === WorkOrderExtras::APPROVE ? array_column($request->decisions(), 'id') : [];
            if ($invoicer->draftAfterDecision($workOrder, $user, $approved) !== null) {
                $this->audit->record('factuur_concept_uit_werkorder', $user->id, ['werkorder' => $workOrder->number, 'automatisch' => true]);
            }
        }

        return $this->block($workOrder, $user);
    }

    private function block(WorkOrder $workOrder, User $user, int $status = 200): JsonResponse
    {
        $decides = $user->hasRight(self::DECIDES);
        $open = $workOrder->status !== WorkOrder::CANCELLED && ! WorkOrderCostingRecord::isFinal($workOrder->id) && $user->hasRight('werkorders.bewerken');
        $rate = $decides ? $this->settings->get()['hourly_rate_cents'] : 0;
        $totals = ['articles' => 0, 'hours' => 0, 'approved' => 0];
        $lines = [];
        $extras = $this->extras->of($workOrder->id);
        $billed = $this->extras->onInvoice($extras);
        $isBilled = static fn (WorkOrderExtra $extra): bool => $extra->invoice_id !== null && isset($billed[$extra->invoice_id]);
        // An approved line that comes on no invoice by itself any more: it waits for "Goedkeuren, op de factuur".
        $waits = static fn (WorkOrderExtra $extra): bool => $extra->status === WorkOrderExtra::APPROVED && ! $isBilled($extra);
        $afterwards = $decides && array_filter($extras, $waits) !== [] && ($workOrder->status === WorkOrder::DONE || WorkOrderInvoicer::invoiced($workOrder));
        foreach ($extras as $extra) {
            $article = $extra->kind === WorkOrderExtra::ARTICLE;
            $price = $extra->unit_price_cents ?? $rate;
            $amount = InvoiceMath::lineAmount($extra->quantity_hundredths, $price);
            $totals[$article ? 'articles' : 'hours'] += $amount;
            $totals['approved'] += $extra->status === WorkOrderExtra::APPROVED ? $amount : 0;
            $lines[] = [
                'id' => $extra->id, 'kind' => $extra->kind, 'status' => $extra->status, 'status_label' => WorkOrderExtra::STATUSES[$extra->status] ?? $extra->status,
                'article_id' => $extra->article_id, 'code' => $extra->code, 'description' => $extra->description, 'unit' => $extra->unit, 'quantity_hundredths' => $extra->quantity_hundredths,
                'created_by_name' => $extra->created_by_name, 'created_at' => $extra->created_at?->toIso8601String(), 'submitted_at' => $extra->submitted_at?->toIso8601String(),
                'invoiced' => $isBilled($extra),
                'to_bill' => $afterwards && $waits($extra),
                'editable' => $open && $extra->status === WorkOrderExtra::DRAFT,
                ...($article ? ['article_price_cents' => $price, 'article_amount_cents' => $amount] : []),
                ...($decides ? ['unit_price_cents' => $price, 'amount_cents' => $amount] : []),
            ];
        }

        return new JsonResponse([
            'data' => $lines,
            // The total of the extra articles excl. VAT; it follows the right to see article prices.
            'article_amount_cents' => $totals['articles'],
            'can_edit' => $open,
            'can_decide' => $open && $decides,
            ...($decides ? ['totals' => ['articles_cents' => $totals['articles'], 'hours_cents' => $totals['hours'], 'total_cents' => $totals['articles'] + $totals['hours'], 'approved_cents' => $totals['approved']]] : []),
        ], $status, ['Cache-Control' => 'no-store']);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
