<?php

namespace App\Domains\Quotes\Installation;

use App\Support\Money;

/**
 * What the actual crew of an Installatie job costs the company (ADR 0172, Melding: TAK-0365). The lead installer is always
 * there; a helper works at a tempo of the lead installer on a number of days, a hired company takes over hours for an
 * amount. Internal only: nothing here ever reaches the price of the customer.
 *
 * @phpstan-import-type Crew from InstallationInput
 *
 * @phpstan-type CrewResult array{days: int, lead_minutes_hundredths: int, helper_minutes_hundredths: int, labour_cost_cents: int, travel_cost_cents: int, company_cost_cents: int, cost_cents: int}
 */
final class CrewCosts
{
    /**
     * @param  Crew  $crew
     * @param  int  $plannedMinutes  the hours of a lead installer in the price
     * @param  int  $workMinutes  work time per person per day
     * @return CrewResult
     */
    public static function of(array $crew, int $plannedMinutes, int $workMinutes, int $perVan, int $km, int $travelMinutes, int $kmRateCents, int $leadCostCents): array
    {
        $companyCost = 0;
        $left = $plannedMinutes;
        foreach ($crew['companies'] as $company) {
            // hours in hundredths x 60 = minutes in hundredths.
            $left -= $company['hours_hundredths'] * 60;
            $companyCost += $company['travel_cents'] + ($company['hourly'] ? Money::mulDiv($company['hours_hundredths'], $company['amount_cents'], 100) : $company['amount_cents']);
        }
        $left = max(0, $left);

        $workMinutes = max(1, $workMinutes);
        $capacity = 0;
        $vanDays = 0;
        $days = 0;
        $present = array_fill(0, count($crew['helpers']), 0);
        while ($capacity < $left && $days < 1000) {
            $days++;
            $people = 1;
            $capacity += $workMinutes;
            foreach ($crew['helpers'] as $index => $helper) {
                if ($helper['days'] === null || $days <= $helper['days']) {
                    $people++;
                    $present[$index]++;
                    $capacity += intdiv($workMinutes * $helper['tempo_pct'], 100);
                }
            }
            $vanDays += intdiv($people + max(1, $perVan) - 1, max(1, $perVan));
        }

        $leadMinutes = $left;
        $helperMinutes = 0;
        $labour = 0;
        $travel = Money::mulDiv($vanDays * $km, $kmRateCents, 100) + Money::mulDiv($days * $travelMinutes, $leadCostCents, 6000);
        foreach ($crew['helpers'] as $index => $helper) {
            $paid = $present[$index] * $workMinutes;
            $helperMinutes += $paid;
            $leadMinutes -= intdiv($paid * $helper['tempo_pct'], 100);
            $labour += Money::mulDiv($paid, $helper['cost_rate_cents'], 6000);
            $travel += Money::mulDiv($present[$index] * $travelMinutes, $helper['cost_rate_cents'], 6000);
        }
        $leadMinutes = max(0, $leadMinutes);
        $labour += Money::mulDiv($leadMinutes, $leadCostCents, 6000);

        return [
            'days' => $days, 'lead_minutes_hundredths' => $leadMinutes, 'helper_minutes_hundredths' => $helperMinutes,
            'labour_cost_cents' => $labour, 'travel_cost_cents' => $travel, 'company_cost_cents' => $companyCost,
            'cost_cents' => $labour + $travel + $companyCost,
        ];
    }
}
