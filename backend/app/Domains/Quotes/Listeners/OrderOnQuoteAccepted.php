<?php

namespace App\Domains\Quotes\Listeners;

use App\Domains\Quotes\QuoteAccepted;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteDecisionNotifier;
use App\Domains\Quotes\QuoteOrderConverter;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Orders\OrderConfirmations;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A customer's online acceptance makes the sales order by itself (TAK-0040, module verkooporder-automatisch): the
 * non-labour lines at the quote prices, stock reserved, own VO number. The customer gets one combined mail (thanks
 * plus order confirmation) and the company one notice. Where no order can be made (nothing to deliver, a discount, an
 * order exists already) the normal acceptance mails go out instead, so the customer never gets nothing.
 */
final class OrderOnQuoteAccepted implements ShouldQueue
{
    public int $tries = 3;

    public function __construct(
        private readonly QuoteOrderConverter $converter,
        private readonly QuoteDecisionNotifier $notifier,
        private readonly OrderConfirmations $confirmations,
        private readonly QuoteBook $book,
        private readonly Modules $modules,
    ) {}

    public function handle(QuoteAccepted $event): void
    {
        if ($this->skips($event)) {
            return;
        }
        try {
            $result = $this->converter->convertAutomatically($event->quoteId);
        } catch (QuoteRefused) {
            $result = null;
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
