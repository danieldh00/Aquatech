<?php

namespace App\Domains\Klanten\PersonData;

use App\Domains\Klanten\Customer;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/**
 * The rights of a person under the AVG on a customer: the access export (one Excel file with a sheet per kind of
 * data) and erasure. The customer record itself comes from CustomerRecordSource; every other domain that holds
 * personal data joins with a PersonDataSource tagged in the container.
 */
final class PersonDataService
{
    public function __construct(
        private readonly Container $container,
        private readonly CustomerRecordSource $record,
        private readonly XlsxWriter $writer,
    ) {}

    /**
     * The access export as the bytes of an .xlsx file.
     */
    public function export(Customer $customer): string
    {
        $sheets = [];
        foreach ($this->sources() as $source) {
            foreach ($source->sheets($customer) as $sheet) {
                $sheets[] = ['name' => $sheet->name, 'header' => $sheet->header, 'rows' => $sheet->rows];
            }
        }

        return $this->writer->build($sheets);
    }

    /**
     * Why the person cannot be erased now, from every source.
     *
     * @return list<string>
     */
    public function blockers(Customer $customer): array
    {
        $reasons = [];
        foreach ($this->sources() as $source) {
            array_push($reasons, ...$source->blockers($customer));
        }

        return $reasons;
    }

    /**
     * What to know before erasing, from every source that has something to say; it does not stop the erasure.
     *
     * @return list<string>
     */
    public function warnings(Customer $customer): array
    {
        $warnings = [];
        foreach ($this->sources() as $source) {
            if ($source instanceof PersonDataWarnings) {
                array_push($warnings, ...$source->warnings($customer));
            }
        }

        return $warnings;
    }

    /**
     * Erases the person in one transaction: everything or nothing.
     *
     * @return array<string, int> counts per kind (`kept_...` = kept because of the retention duty)
     */
    public function anonymize(Customer $customer): array
    {
        return DB::transaction(function () use ($customer): array {
            $retained = [];
            foreach ($this->sources() as $source) {
                array_push($retained, ...$source->retainedDebtorIds($customer));
            }

            // The other domains first: they may need the customer's e-mail address or account, which the customer
            // record erases.
            $counts = [];
            foreach ([...$this->domainSources(), $this->record] as $source) {
                foreach ($source->anonymize($customer) as $kind => $count) {
                    $counts[$kind] = ($counts[$kind] ?? 0) + $count;
                }
            }
            foreach ($this->record->anonymizeDebtors($customer, array_values(array_unique($retained))) as $kind => $count) {
                $counts[$kind] = ($counts[$kind] ?? 0) + $count;
            }

            return $counts;
        });
    }

    /**
     * The access export for a guest without customer card, found by e-mail address (Melding: TAK-0334).
     */
    public function exportGuest(string $email): string
    {
        return $this->writer->build(array_map(
            static fn (PersonSheet $sheet): array => ['name' => $sheet->name, 'header' => $sheet->header, 'rows' => $sheet->rows],
            $this->guestSheets($email),
        ));
    }

    /**
     * @return list<PersonSheet>
     */
    public function guestSheets(string $email): array
    {
        $sheets = [];
        foreach ($this->guestSources() as $source) {
            array_push($sheets, ...$source->sheets($email));
        }

        return $sheets;
    }

    /**
     * @return list<string>
     */
    public function guestBlockers(string $email): array
    {
        $reasons = [];
        foreach ($this->guestSources() as $source) {
            array_push($reasons, ...$source->blockers($email));
        }

        return $reasons;
    }

    /**
     * Erases a guest in one transaction: everything or nothing.
     *
     * @return array<string, int>
     */
    public function anonymizeGuest(string $email): array
    {
        return DB::transaction(function () use ($email): array {
            $counts = [];
            foreach ($this->guestSources() as $source) {
                foreach ($source->anonymize($email) as $kind => $count) {
                    $counts[$kind] = ($counts[$kind] ?? 0) + $count;
                }
            }

            return $counts;
        });
    }

    /**
     * Every table a source covers, for the convention test and the documentation of what erasure reaches.
     *
     * @return list<string>
     */
    public function coveredTables(): array
    {
        $tables = [];
        foreach ($this->sources() as $source) {
            array_push($tables, ...$source->tables());
        }

        return array_values(array_unique($tables));
    }

    /**
     * The customer record first, then every domain.
     *
     * @return list<PersonDataSource>
     */
    private function sources(): array
    {
        return [$this->record, ...$this->domainSources()];
    }

    /**
     * @return list<GuestDataSource>
     */
    private function guestSources(): array
    {
        $sources = [];
        foreach ($this->container->tagged(GuestDataSource::TAG) as $source) {
            if ($source instanceof GuestDataSource) {
                $sources[] = $source;
            }
        }

        return $sources;
    }

    /**
     * The sources the other domains tagged in the container.
     *
     * @return list<PersonDataSource>
     */
    private function domainSources(): array
    {
        $sources = [];
        foreach ($this->container->tagged(PersonDataSource::TAG) as $source) {
            if ($source instanceof PersonDataSource) {
                $sources[] = $source;
            }
        }

        return $sources;
    }
}
