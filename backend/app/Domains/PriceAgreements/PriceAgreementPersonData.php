<?php

namespace App\Domains\PriceAgreements;

use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataSource;
use App\Domains\Klanten\PersonData\PersonScrub;
use App\Domains\Klanten\PersonData\PersonSheet;
use Illuminate\Database\Eloquent\Builder;

/**
 * The own price agreements of a customer under the AVG (Melding: TAK-0547). The project and the note are free text that
 * can name the person or the garden. On erasure the agreements are deleted: nobody orders with them any more, and orders
 * and quotes keep the price they were made with.
 */
final class PriceAgreementPersonData implements PersonDataSource
{
    private const int EXPORT_LIMIT = 2000;

    public function tables(): array
    {
        return ['customer_price_agreements'];
    }

    public function sheets(Customer $customer): array
    {
        $rows = [];
        foreach ($this->query($customer)->orderBy('created_at')->limit(self::EXPORT_LIMIT)->get(['id', 'kind', 'project', 'note', 'valid_until', 'created_at']) as $agreement) {
            $rows[] = [$agreement->kind, $agreement->project, $agreement->note, $agreement->valid_until?->toDateString(), $agreement->created_at?->toIso8601String()];
        }

        return [new PersonSheet('Prijsafspraken', ['Soort', 'Project', 'Notitie', 'Geldig t/m', 'Aangemaakt'], $rows)];
    }

    public function blockers(Customer $customer): array
    {
        return [];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer $customer): array
    {
        return ['price_agreements' => PersonScrub::count($this->query($customer)->delete())];
    }

    /**
     * @return Builder<CustomerPriceAgreement>
     */
    private function query(Customer $customer): Builder
    {
        return CustomerPriceAgreement::query()->where('customer_id', $customer->id);
    }
}
