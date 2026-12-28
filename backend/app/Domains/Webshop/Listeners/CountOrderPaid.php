<?php

namespace App\Domains\Webshop\Listeners;

use App\Domains\Logboek\AppLog;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\Orders\WebOrderPaid;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Counts the funnel step "paid" of the shop when an order is paid. A counter never breaks the order: a failure is only logged.
 */
final class CountOrderPaid
{
    public function __construct(private readonly ShopFunnel $funnel) {}

    public function handle(WebOrderPaid $event): void
    {
        try {
            $this->funnel->count('paid');
        } catch (Throwable $error) {
            Log::warning('Funnel step not counted', ['step' => 'paid', 'error' => AppLog::describe($error)]);
        }
    }
}
