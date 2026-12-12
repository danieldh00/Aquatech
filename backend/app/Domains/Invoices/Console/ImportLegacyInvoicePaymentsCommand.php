<?php

namespace App\Domains\Invoices\Console;

use App\Domains\Invoices\Payments\LegacyInvoicePaymentsImport;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Support\Legacy\LegacySchema;
use Illuminate\Console\Command;
use Throwable;

/**
 * Takes over the online invoice payments, sent payment reminders and reminder settings of the old app (ADR 0053),
 * from the old schema in this database (LEGACY_DB_SCHEMA). With --auto it is a step of the first start: once, after
 * the invoices and the settings, never an error that stops the start.
 */
final class ImportLegacyInvoicePaymentsCommand extends Command
{
    protected $signature = 'factuurbetalingen:import-oud
        {--auto : Eerste start (container migrate): één keer, na de facturen en de instellingen, nooit een fout}
        {--dry-run : Do everything, then roll back}';

    protected $description = 'Neem online factuurbetalingen, verstuurde betalingsherinneringen en hun instellingen over uit de oude app (veilig opnieuw te draaien)';

    public function handle(LegacyInvoicePaymentsImport $import): int
    {
        $auto = (bool) $this->option('auto');
        $settings = new Settings;
        if ($auto && $settings->isStored('invoicePaymentsImport')) {
            return self::SUCCESS;
        }
        if ($auto && (! $settings->isStored('invoicesImport') || ! $settings->isStored('settingsImport'))) {
            $this->warn('Factuurbetalingen overnemen wacht tot de facturen en de instellingen zijn overgenomen.');

            return self::SUCCESS;
        }
        try {
            $legacy = LegacySchema::fromConfig();
            if (! $legacy->has('invoices')) {
                $this->warn('Geen oude database gevonden (LEGACY_DB_SCHEMA): niets te doen.');

                return self::SUCCESS;
            }
            $counts = $import->run($legacy, (bool) $this->option('dry-run'));
        } catch (Throwable $exception) {
            $message = Takeover::failed('factuurbetalingen', $exception, $auto);
            $auto ? $this->warn('Factuurbetalingen overnemen mislukt: '.$message) : $this->error('Overnemen mislukt: '.$message);

            return $auto ? self::SUCCESS : self::FAILURE;
        }
        if ($auto) {
            Takeover::succeeded('factuurbetalingen');
            $settings->set('invoicePaymentsImport', ['at' => now()->toIso8601String(), ...$counts]);
        }
        $this->table(['Onderdeel', 'Aantal'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($counts), $counts));
        if ($this->option('dry-run')) {
            $this->warn('Proefrun: er is niets opgeslagen.');
        }

        return self::SUCCESS;
    }
}
