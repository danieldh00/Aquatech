<?php

namespace App\Domains\Invoices\Console;

use App\Domains\Invoices\Visma\VismaError;
use App\Domains\Invoices\Visma\VismaLogbook;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use Illuminate\Console\Command;

/**
 * The timer of the Visma connection (ADR 0051, every 10 minutes from routes/console.php): sends what waits when
 * the connection sends automatically, and removes log lines older than the retention of the audit log.
 */
final class VismaSyncCommand extends Command
{
    protected $signature = 'visma:sync';

    protected $description = 'Stuur wachtende facturen naar Visma (alleen met automatisch doorsturen aan)';

    public function handle(VismaSettings $visma, VismaSync $sync, VismaLogbook $log, Modules $modules, Settings $settings): int
    {
        $log->prune($settings->int('auditRetentionDays'));
        $choices = $visma->get();
        if (! $modules->isOn('visma') || ! $visma->connected() || ! $choices['auto_sync'] || $choices['paused']) {
            $this->line('Niets te doen.');

            return self::SUCCESS;
        }
        try {
            $out = $sync->sync(['source' => 'automatisch']);
        } catch (VismaError $error) {
            $this->warn('Visma: '.$error->reason);

            return self::SUCCESS;
        }
        $this->line(sprintf('Verstuurd: %d, mislukt: %d.', $out['sent'], $out['failed']));

        return self::SUCCESS;
    }
}
