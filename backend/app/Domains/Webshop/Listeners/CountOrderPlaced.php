<?php

namespace App\Domains\Webshop\Listeners;

use App\Domains\Logboek\AppLog;
use App\Domains\Webshop\Insights\ShopFunnel;
use App\Domains\Webshop\Orders\WebOrderPlaced;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Counts the funnel step "order" of the shop when an order is placed. A counter never breaks the order: a failure is only logged.
 */
final class CountOrderPlaced
{
    public function __construct(private readonly ShopFunnel $funnel) {}

    public function handle(WebOrderPlaced $event): void
    {
        try {
            $this->funnel->count('order');
        } catch (Throwable $error) {
            Log::warning('Funnel step not counted', ['step' => 'order', 'error' => AppLog::describe($error)]);
        }
    }
}
