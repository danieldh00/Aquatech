<?php

namespace App\Domains\Quotes\Listeners;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\QuoteAccepted;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteDecisionNotifier;
use App\Domains\Quotes\QuoteOrderConverter;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Orders\OrderConfirmations;
use App\Domains\WorkOrders\Listeners\WorkOrderOnAcceptance;
use Illuminate\Contracts\Queue\ShouldQueue;
use Throwable;

/**
 * A customer's online acceptance makes the sales order by itself (TAK-0040, module verkooporder-automatisch): the
 * non-labour lines at the quote prices, stock reserved, own VO number. The customer gets one combined mail (thanks
 * plus order confirmation) and the company one notice. Where no order can be made (nothing to deliver, a discount, an
 * order exists already) the normal acceptance mails go out instead, so the customer never gets nothing.
 */
final class OrderOnQuoteAccepted implements ShouldQueue
{
    public int $tries = 3;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    public function __construct(
        private readonly QuoteOrderConverter $converter,
        private readonly QuoteDecisionNotifier $notifier,
        private readonly OrderConfirmations $confirmations,
        private readonly QuoteBook $book,
        private readonly Modules $modules,
        private readonly WorkOrderOnAcceptance $workOrders,
        private readonly AuditLog $audit,
    ) {}

    public function handle(QuoteAccepted $event): void
    {
        if ($this->skips($event)) {
            return;
        }
        $result = null;
        try {
            $result = $this->converter->convertAutomatically($event->quoteId);
        } catch (QuoteRefused $refused) {
            $this->audit->record('offerte_automatisch_omzetten_mislukt', null, ['quote' => $event->quoteId, 'reden' => $refused->getMessage()]);
        } catch (Throwable $exception) {
            // The conversion (audit included) is one transaction, so nothing is left behind and the fallback below is safe.
            report($exception);
            $this->audit->record('offerte_automatisch_omzetten_mislukt', null, ['quote' => $event->quoteId, 'fout' => $exception::class]);
        }
        // The work order follows the order step: labour only when the order carries the material, otherwise complete.
        try {
            $this->workOrders->create($event->quoteId, null, $result !== null);
        } catch (Throwable $exception) {
            $this->audit->record('werkorder_automatisch_mislukt', null, ['quote' => $event->quoteId, 'fout' => $exception::class]);
        }
        if ($result === null) {
            $this->notifier->accepted($event->quoteId);

            return;
        }
        $this->confirmations->sendForQuote($result['order']->id, $this->book->fresh($event->quoteId)->number);
    }

    /**
     * Whether this acceptance is not handled here: staff set the status themselves, or the module is off, or the
     * quote does not qualify. NotifyOnQuoteAccepted uses the same rule, so exactly one of the two mails the customer.
     */
    private function skips(QuoteAccepted $event): bool
    {
        return $event->actorId !== null || ! $this->modules->isOn('verkooporder-automatisch') || ! $this->converter->appliesAutomatically($event->quoteId);
    }
}
