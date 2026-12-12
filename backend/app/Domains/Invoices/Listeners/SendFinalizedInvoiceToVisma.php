<?php

namespace App\Domains\Invoices\Listeners;

use App\Domains\Invoices\InvoiceFinalized;
use App\Domains\Invoices\Visma\VismaError;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;
use App\Domains\Settings\Modules;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Shortly after an invoice became final, a round to Visma when the connection sends automatically (ADR 0051). The
 * round takes everything that waits, so a failed one is caught up by the next invoice or the timer (visma:sync).
 */
final class SendFinalizedInvoiceToVisma implements ShouldQueue
{
    public int $delay = 5;

    public function __construct(private readonly VismaSettings $settings, private readonly VismaSync $sync, private readonly Modules $modules) {}

    public function shouldQueue(InvoiceFinalized $event): bool
    {
        $choices = $this->settings->get();

        return $this->modules->isOn('visma') && $this->settings->connected() && $choices['auto_sync'] && ! $choices['paused'];
    }

    public function handle(InvoiceFinalized $event): void
    {
        try {
            $this->sync->sync(['source' => 'automatisch']);
        } catch (VismaError $error) {
            Log::warning('Visma: sending failed: '.$error->reason);
        }
    }
}
