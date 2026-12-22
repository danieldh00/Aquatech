<?php

namespace App\Domains\Invoices\Payments\Jobs;

use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Webshop\Orders\PaymentProviderError;
use App\Support\Queue\LongQueue;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * One round that asks Mollie about invoice payments of the last 7 days the webhook never reported (TAK-0124).
 * On the queue for long work, so a slow answer never holds up the scheduler (Melding: TAK-0337). Unique: a round that
 * still waits or runs is not queued twice.
 */
final class ReconcileInvoicePaymentsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 1200;

    /** Seconds the unique lock holds at most, so a round that was killed does not block the next ones for long. */
    public int $uniqueFor = 3600;

    public function __construct()
    {
        $this->onConnection(LongQueue::connection());
    }

    public function handle(InvoicePayments $payments): void
    {
        try {
            $payments->reconcile(CarbonImmutable::now()->subDays(7));
        } catch (PaymentProviderError $error) {
            Log::warning('Invoice payments could not be reconciled', ['error' => $error->getMessage()]);
        }
    }
}
