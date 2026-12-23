<?php

namespace App\Domains\Quotes\Instalments;

use App\Domains\Invoices\InvoiceRefused;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Settings\Modules;
use App\Domains\WorkOrders\WorkOrderRefused;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The hourly round of payment moments (ADR 0176): warns the company some days before an instalment and asks the ones whose
 * moment has come. An instalment is handled once (`reached_at`); a draft someone removes does not come back by itself.
 */
final class InstalmentRound
{
    public function __construct(private readonly InstalmentInvoicer $invoicer, private readonly PaymentSchedules $schedules, private readonly Modules $modules) {}

    /**
     * @return array{asked: int, noticed: int, failed: int}
     */
    public function run(?CarbonImmutable $today = null): array
    {
        $result = ['asked' => 0, 'noticed' => 0, 'failed' => 0];
        if (! $this->modules->isOn('facturen')) {
            return $result;
        }
        // As a plain date, like the dates it is compared with.
        $today = CarbonImmutable::parse(($today ?? CarbonImmutable::now('Europe/Amsterdam'))->toDateString());
        $materialDays = $this->schedules->get()['material_days'];
        $quotes = Quote::query()->select(Quote::COLUMNS)->where('status', Quote::ACCEPTED)->whereNull('deleted_at')
            ->whereIn('id', QuoteInstalment::query()->select('quote_id')->whereNull('reached_at'))->lazyById(200);
        foreach ($quotes as $quote) {
            try {
                foreach ($this->quote($quote, $materialDays, $today) as $key => $count) {
                    $result[$key] += $count;
                }
            } catch (Throwable $error) {
                $result['failed']++;
                Log::error('Payment moments of a quote not handled', ['quote' => $quote->number, 'error' => $error::class]);
            }
        }

        return $result;
    }

    /**
     * @return array{asked: int, noticed: int}
     */
    private function quote(Quote $quote, int $materialDays, CarbonImmutable $today): array
    {
        $result = ['asked' => 0, 'noticed' => 0];
        // Billed as a whole, now or before a credit note: what is left of the plan is for a person.
        if (InstalmentPlans::finals($quote->id, true)->exists()) {
            QuoteInstalment::query()->where('quote_id', $quote->id)->whereNull('reached_at')->update(['reached_at' => CarbonImmutable::now()]);

            return $result;
        }
        $moments = InstalmentMoments::of($quote, $materialDays, $today);
        foreach (QuoteInstalment::ofQuote($quote->id) as $row) {
            if ($row->reached_at !== null) {
                continue;
            }
            if ($moments->reached($row)) {
                $result['asked'] += $this->ask($quote, $row) ? 1 : 0;

                continue;
            }
            $days = $row->daysOf(PaymentSchedules::NOTICE);
            $expected = $moments->expected($row);
            if ($days === null || $expected === null || $row->noticed_at !== null || $expected->subDays($days)->greaterThan($today)) {
                continue;
            }
            // Claimed first, so a second round never sends it again.
            if (QuoteInstalment::query()->whereKey($row->id)->whereNull('noticed_at')->update(['noticed_at' => CarbonImmutable::now()]) === 1) {
                $this->invoicer->tell($quote, "Binnenkort termijn {$row->position} van offerte {$quote->number}", [
                    "Termijn {$row->position} ({$row->moment_name}) van offerte {$quote->number} is naar verwachting op ".$expected->format('d-m-Y').' aan de beurt.',
                ], '/app/offertes/'.$quote->id);
                $result['noticed']++;
            }
        }

        return $result;
    }

    private function ask(Quote $quote, QuoteInstalment $row): bool
    {
        try {
            $this->invoicer->ask($quote, $row, null);

            return true;
        } catch (QuoteRefused|InvoiceRefused|WorkOrderRefused $refused) {
            // Nothing left to ask: done. Anything else (an earlier invoice is still a draft) is tried again next hour.
            if ($refused instanceof QuoteRefused && in_array($refused->reason, ['instalment_settled', 'nothing_to_invoice', 'already_invoiced'], true)) {
                QuoteInstalment::query()->whereKey($row->id)->update(['reached_at' => CarbonImmutable::now()]);
            }

            return false;
        }
    }
}
