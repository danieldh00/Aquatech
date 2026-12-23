<?php

namespace App\Domains\Invoices;

use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The credit note of a completed webshop return (ADR 0052): the approved pieces against the final invoices of the order,
 * plus the shipping when a private customer has sent everything back (with earlier returns). One credit note per return
 * and invoice (unique index); running twice changes nothing, and a draft left behind is finalised on the next run.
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
     * The credit notes of the return, made when they do not exist yet; the answer is the first one. Null when invoicing webshop orders is off, the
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
        $made = $this->creditsOf($returnId);
        if ($made === []) {
            $return = WebReturn::query()->select(['id', 'web_order_id', 'number', 'status'])->whereKey($returnId)->first();
            $ready = $return !== null && ($return->status === WebReturn::COMPLETED || ($return->status === WebReturn::APPROVED && $settings['web_credit_on_approval']));
            if ($return === null || ! $ready) {
                return null;
            }
            try {
                // All or none: a run that stops halfway starts again with every invoice.
                $made = DB::transaction(fn (): array => $this->make($return));
            } catch (UniqueConstraintViolationException) {
                // Another worker made them at the same moment.
                $made = $this->creditsOf($returnId);
            }
        }
        $credits = array_map(fn (Invoice $credit): Invoice => $this->finish($credit, $settings['web_orders_finalize']), $made);

        return $credits[0] ?? null;
    }

    /**
     * The credit notes of a return that exist, oldest first.
     *
     * @return list<Invoice>
     */
    private function creditsOf(string $returnId): array
    {
        return array_values(array_map(
            fn (Invoice $row): Invoice => $this->book->fresh($row->id),
            Invoice::query()->select(['id'])->where('web_return_id', $returnId)->orderBy('created_at')->orderBy('id')->get()->all(),
        ));
    }

    /**
     * Credits the returned pieces on the final invoices of the order (one per delivery and per addition), the newest
     * first: the shipping is on the first invoice, so by then it is known whether the customer keeps anything. A line
     * added later with its own invoice is credited there and nowhere else, also when the original has the same code.
     *
     * @return list<Invoice>
     */
    private function make(WebReturn $return): array
    {
        $originals = Invoice::query()->select(['id', 'web_order_change_id'])->where('web_order_id', $return->web_order_id)->where('kind', Invoice::INVOICE)
            ->where('status', '!=', Invoice::DRAFT)->orderByDesc('created_at')->orderByDesc('id')->get();
        if ($originals->isEmpty()) {
            // No final invoice (yet): the beheerder credits by hand in Facturen once it is there.
            Log::info('Retour zonder definitieve factuur: geen creditnota gemaakt', ['return' => $return->number]);

            return [];
        }
        $wanted = $this->returnedPieces($return);
        $private = WebOrder::query()->whereKey($return->web_order_id)->value('customer_group') !== Buyer::BUSINESS;
        $keepsPieces = false;
        $credits = [];
        foreach ($wanted === [] ? [] : $originals as $row) {
            $wanted[(string) $row->web_order_change_id] ??= [];
            $original = $this->book->fresh($row->id);
            $credit = $this->lifecycle->creditPart(
                $original,
                $this->picker($wanted[(string) $row->web_order_change_id], $keepsPieces, $private),
                ['web_return_id' => $return->id],
                'Creditering van factuur '.$original->number.' voor retour '.$return->number,
                null,
            );
            if ($credit !== null) {
                $credits[] = $credit;
            }
        }
        $rest = array_keys(array_replace([], ...array_values(array_map(array_filter(...), $wanted))));
        if ($rest !== []) {
            Log::warning('Retour niet helemaal gecrediteerd: niet alle stuks staan op een definitieve factuur', ['return' => $return->number, 'codes' => $rest]);
        }

        return $credits;
    }

    /**
     * Per line of the invoice how much to credit: the returned pieces by code, in invoice order. The lines without a code
     * follow when no piece is left: the deposit settled on this invoice, and the shipping only for a private
     * customer who keeps nothing of the order at all.
     *
     * @param  array<string, int>  $wanted  upper-case code => hundredths returned and not credited yet
     * @param  bool  $keepsPieces  whether the customer keeps pieces of the order, over all invoices so far
     * @return callable(InvoiceLine, int): int
     */
    private function picker(array &$wanted, bool &$keepsPieces, bool $private): callable
    {
        $piecesLeft = false;

        return function (InvoiceLine $line, int $left) use (&$wanted, &$keepsPieces, &$piecesLeft, $private): int {
            $code = mb_strtoupper((string) $line->code);
            if ($code === '') {
                $shipping = $private && ! $keepsPieces && $line->revenue_group === 'overig';

                return ! $piecesLeft && ($line->is_deposit || $shipping) ? $left : 0;
            }
            $take = min($left, $wanted[$code] ?? 0);
            $wanted[$code] = ($wanted[$code] ?? 0) - $take;
            if ($take < $left) {
                $piecesLeft = true;
                $keepsPieces = true;
            }

            return $take;
        };
    }

    /**
     * The approved pieces of the return in hundredths, per order-line code: under the id of the change for a line that has
     * its own additional invoice (final or not), under '' for every other line.
     *
     * @return array<string, array<string, int>>
     */
    private function returnedPieces(WebReturn $return): array
    {
        $changes = Invoice::query()->where('web_order_id', $return->web_order_id)->where('kind', Invoice::INVOICE)->whereNotNull('web_order_change_id')->pluck('web_order_change_id')->all();
        $rows = WebReturnLine::query()->join('web_order_lines', 'web_order_lines.id', '=', 'web_return_lines.web_order_line_id')
            ->where('web_return_lines.web_return_id', $return->id)->where('web_return_lines.qty', '>', 0)
            ->select(['web_order_lines.code', 'web_order_lines.added_by_change_id', 'web_return_lines.qty'])->toBase()->get();
        $wanted = [];
        foreach ($rows as $row) {
            /** @var object{code: string, added_by_change_id: string|null, qty: int|string} $row */
            $code = mb_strtoupper($row->code);
            $change = in_array($row->added_by_change_id, $changes, true) ? (string) $row->added_by_change_id : '';
            $wanted[$change][$code] = ($wanted[$change][$code] ?? 0) + (int) $row->qty * 100;
        }

        return $wanted;
    }

    /** Finalises a draft credit note when webshop invoices are finalised at once. */
    private function finish(Invoice $credit, bool $finalize): Invoice
    {
        return $finalize && $credit->isDraft() ? $this->lifecycle->finalize($credit, null) : $credit;
    }
}
