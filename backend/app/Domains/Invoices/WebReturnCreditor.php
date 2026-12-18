<?php

namespace App\Domains\Invoices;

use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/**
 * The credit note of a completed webshop return (ADR 0052): the approved pieces against the final invoice of the order,
 * plus the shipping when a private customer has sent everything back (with earlier returns). One credit note per return
 * (unique index); running twice changes nothing, and a draft left behind is finalised on the next run.
 *
 * Reads the return and the order through the models of the domain Webshop, read-only, like WebOrderInvoicer.
 */
final class WebReturnCreditor
{
    public function __construct(
        private readonly InvoiceBook $book,
        private readonly InvoiceLifecycle $lifecycle,
        private readonly InvoiceSettings $settings,
    ) {}

    /**
     * The credit note of the return, made when it does not exist yet. Null when invoicing webshop orders is off, the
     * return is not completed (approved is enough with the setting "credit on approval"), the order has no final invoice, or nothing of the return is still on the invoice.
     *
     * @throws InvoiceRefused
     */
    public function credit(string $returnId): ?Invoice
    {
        $settings = $this->settings->get();
        if (! $settings['web_orders']) {
            return null;
        }
        $existing = Invoice::query()->where('web_return_id', $returnId)->value('id');
        if (is_string($existing)) {
            return $this->finish($this->book->fresh($existing), $settings['web_orders_finalize']);
        }
        $return = WebReturn::query()->select(['id', 'web_order_id', 'number', 'status'])->whereKey($returnId)->first();
        $ready = $return !== null && ($return->status === WebReturn::COMPLETED || ($return->status === WebReturn::APPROVED && $settings['web_credit_on_approval']));
        if ($return === null || ! $ready) {
            return null;
        }
        $originalId = Invoice::query()->where('web_order_id', $return->web_order_id)->where('kind', Invoice::INVOICE)
            ->whereNull('web_order_change_id')->where('status', '!=', Invoice::DRAFT)->orderBy('created_at')->orderBy('id')->value('id');
        if (! is_string($originalId)) {
            // No final invoice (yet): the beheerder credits by hand in Facturen once it is there.
            Log::info('Retour zonder definitieve factuur: geen creditnota gemaakt', ['return' => $return->number]);

            return null;
        }
        $wanted = $this->returnedPieces($return->id);
        if ($wanted === []) {
            return null;
        }
        $group = WebOrder::query()->whereKey($return->web_order_id)->value('customer_group');
        $original = $this->book->fresh($originalId);

        try {
            $credit = $this->lifecycle->creditPart(
                $original,
                $this->picker($wanted, $group !== Buyer::BUSINESS),
                ['web_return_id' => $return->id],
                'Creditering van factuur '.$original->number.' voor retour '.$return->number,
                null,
            );
        } catch (UniqueConstraintViolationException) {
            // Another worker made it at the same moment.
            $id = Invoice::query()->where('web_return_id', $returnId)->value('id');

            return is_string($id) ? $this->book->fresh($id) : null;
        }

        return $credit === null ? null : $this->finish($credit, $settings['web_orders_finalize']);
    }

    /**
     * Per line of the invoice how much to credit: the returned pieces by code, in invoice order; the shipping line
     * (no code, the last line of a webshop invoice) only for a private customer when no piece is left on the invoice.
     *
     * @param  array<string, int>  $wanted  upper-case code => hundredths returned
     * @return callable(InvoiceLine, int): int
     */
    private function picker(array $wanted, bool $private): callable
    {
        $piecesLeft = false;

        return function (InvoiceLine $line, int $left) use (&$wanted, &$piecesLeft, $private): int {
            $code = mb_strtoupper((string) $line->code);
            if ($code === '') {
                return $private && ! $piecesLeft && $line->revenue_group === 'overig' ? $left : 0;
            }
            $take = min($left, $wanted[$code] ?? 0);
            $wanted[$code] = ($wanted[$code] ?? 0) - $take;
            if ($take < $left) {
                $piecesLeft = true;
            }

            return $take;
        };
    }

    /**
     * The approved pieces of the return per order-line code, in hundredths.
     *
     * @return array<string, int>
     */
    private function returnedPieces(string $returnId): array
    {
        $rows = WebReturnLine::query()->join('web_order_lines', 'web_order_lines.id', '=', 'web_return_lines.web_order_line_id')
            ->where('web_return_lines.web_return_id', $returnId)->where('web_return_lines.qty', '>', 0)
            ->select(['web_order_lines.code', 'web_return_lines.qty'])->toBase()->get();
        $wanted = [];
        foreach ($rows as $row) {
            /** @var object{code: string, qty: int|string} $row */
            $code = mb_strtoupper($row->code);
            $wanted[$code] = ($wanted[$code] ?? 0) + (int) $row->qty * 100;
        }

        return $wanted;
    }

    /** Finalises a draft credit note when webshop invoices are finalised at once. */
    private function finish(Invoice $credit, bool $finalize): Invoice
    {
        return $finalize && $credit->isDraft() ? $this->lifecycle->finalize($credit, null) : $credit;
    }
}
