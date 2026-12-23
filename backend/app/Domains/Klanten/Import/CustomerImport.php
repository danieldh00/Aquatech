<?php

namespace App\Domains\Klanten\Import;

use App\Domains\Adres\AddressText;
use App\Domains\Adres\AddressUnavailable;
use App\Domains\Adres\AddressVerifier;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\CustomerRules;
use App\Domains\Klanten\KlantenText;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Customers from an Excel file (.xlsx, never CSV). A customer is found by e-mail address, else by name; an empty cell
 * leaves an existing customer alone. The same rules as the customer card apply (CustomerRules), plus: a business
 * customer and business data only by an administrator, and an address must exist at the BAG: it is written as the
 * BAG writes it. First `plan` checks everything and writes nothing; the same file with apply writes the good rows.
 * A VAT number is not checked with VIES here (500 calls); the card has the button.
 *
 * @phpstan-import-type ImportRow from CustomerImportPlan
 */
final class CustomerImport
{
    /** At most this many customers per file: every address is checked with the BAG. */
    public const int MAX_CUSTOMERS = 500;

    /** The fields that only an administrator may fill: they decide business prices. */
    private const array BUSINESS_FIELDS = ['company_name', 'kvk_number', 'vat_number'];

    public function __construct(
        private readonly XlsxReader $reader,
        private readonly XlsxWriter $writer,
        private readonly CustomerRules $rules,
        private readonly AddressVerifier $addresses,
    ) {}

    /**
     * @return list<ImportField>
     */
    public function fields(): array
    {
        return [
            new ImportField('name', 'Naam', ['klantnaam', 'contactpersoon', 'naam klant'], 'Jan de Vries', 'Verplicht, hoogstens 120 tekens.', true),
            new ImportField('email', 'E-mail', ['e-mailadres', 'mail', 'emailadres'], 'jan@voorbeeld.nl', 'Hiermee wordt een bestaande klant herkend.'),
            new ImportField('phone', 'Telefoon', ['telefoonnummer', 'tel', 'mobiel'], '06 12345678', 'Cijfers, spaties, + - en haakjes.'),
            new ImportField('address', 'Adres', ['adres compleet'], 'Hoofdstraat 1, 8071 AB Nunspeet', 'Straat, huisnummer, postcode en plaats; wordt bij het BAG gecontroleerd en zo geschreven als het BAG het schrijft.'),
            new ImportField('company_name', 'Bedrijfsnaam', ['bedrijf', 'firma'], '', 'Alleen voor een zakelijke klant (alleen een beheerder).'),
            new ImportField('kvk_number', 'KvK-nummer', ['kvk'], '', '8 cijfers.'),
            new ImportField('vat_number', 'Btw-nummer', ['btw', 'btwnummer'], '', 'Bijvoorbeeld NL123456789B01.'),
            new ImportField('customer_group', 'Klantgroep', ['groep'], 'particulier', 'particulier of zakelijk (zakelijk alleen door een beheerder).'),
            new ImportField('payment_days', 'Betaaltermijn (dagen)', ['betaaltermijn', 'betaaltermijn dagen'], '', '0 tot en met 365; leeg = standaard.'),
            new ImportField('document_language', 'Documenttaal', ['taal'], 'nl', 'nl of en.'),
        ];
    }

    /**
     * The example file: the headings, two example rows and a sheet that explains every column.
     */
    public function template(): string
    {
        $fields = $this->fields();
        $header = array_map(static fn (ImportField $field): string => $field->label, $fields);
        $example = array_map(static fn (ImportField $field): string => $field->example, $fields);
        $second = ['Piet Bakker', 'piet@voorbeeld.nl', '', '', '', '', '', 'particulier', '14', 'en'];

        $explain = [];
        foreach ($fields as $field) {
            $explain[] = [$field->label, $field->required ? 'ja' : 'nee', $field->hint];
        }

        return $this->writer->build([
            ['name' => 'Klanten', 'header' => $header, 'rows' => [$example, $second]],
            ['name' => 'Uitleg', 'header' => ['Kolom', 'Verplicht', 'Uitleg'], 'rows' => $explain],
        ]);
    }

    /**
     * Checks a file against the customers that exist. Writes nothing.
     *
     * @throws SpreadsheetException when the file cannot be read
     */
    public function plan(string $bytes, bool $mayManage): CustomerImportPlan
    {
        $table = $this->reader->read($bytes);
        [$columns, $unknown, $missing] = $this->mapColumns($table['headers']);
        if ($missing !== []) {
            throw new SpreadsheetException(KlantenText::get('import_missing_columns', ['columns' => implode(', ', $missing)]));
        }
        if (count($table['rows']) > self::MAX_CUSTOMERS) {
            throw new SpreadsheetException(KlantenText::get('import_too_many', ['max' => self::MAX_CUSTOMERS]));
        }

        [$byEmail, $byName] = $this->existing();
        $seenEmails = [];
        $seenNames = [];
        /** @var list<ImportRow> $rows */
        $rows = [];
        foreach ($table['rows'] as $line) {
            $values = [];
            foreach ($columns as $field => $index) {
                $values[$field] = $line['cells'][$index] ?? '';
            }
            $rows[] = $this->checkRow($line['line'], $values, $mayManage, $byEmail, $byName, $seenEmails, $seenNames);
        }

        $rows = $this->checkAddresses($rows);
        foreach ($rows as $index => $row) {
            $rows[$index]['status'] = match (true) {
                $row['problems'] !== [] => CustomerImportPlan::WRONG,
                $row['existing'] === null => CustomerImportPlan::NEW,
                $row['changes'] !== [] => CustomerImportPlan::CHANGED,
                default => CustomerImportPlan::UNCHANGED,
            };
        }

        return new CustomerImportPlan($unknown, $rows);
    }

    /**
     * Writes the new and changed rows without problems; every row on its own, so one failure stops no other.
     *
     * @return array{created: int, updated: int, failed: list<array{line: int, message: string}>}
     */
    public function apply(CustomerImportPlan $plan): array
    {
        $created = 0;
        $updated = 0;
        $failed = [];
        foreach ($plan->rows as $row) {
            if (! in_array($row['status'], [CustomerImportPlan::NEW, CustomerImportPlan::CHANGED], true)) {
                continue;
            }
            try {
                DB::transaction(function () use ($row): void {
                    $customer = $row['existing'] ?? new Customer;
                    $fields = $row['wanted'];
                    if (isset($fields['vat_number']) && $fields['vat_number'] !== $customer->vat_number) {
                        // The earlier VIES answer belonged to another number.
                        $fields += ['vat_status' => null, 'vat_checked_at' => null, 'vat_name' => null];
                    }
                    if (isset($fields['customer_group']) && $fields['customer_group'] !== $customer->customer_group) {
                        // A changed group answers an open business request, as on the customer card.
                        $fields['business_requested_at'] = null;
                    }
                    $customer->forceFill($fields)->save();
                    if ($row['existing'] !== null && isset($fields['email'])) {
                        $account = $customer->account()->first();
                        if ($account !== null && $account->email !== $fields['email']) {
                            $account->forceFill(['email' => $fields['email'], 'email_verified_at' => null])->save();
                        }
                    }
                });
                $row['existing'] === null ? $created++ : $updated++;
            } catch (Throwable) {
                $failed[] = ['line' => $row['line'], 'message' => KlantenText::get('import_save_failed')];
            }
        }

        return ['created' => $created, 'updated' => $updated, 'failed' => $failed];
    }

    /**
     * @param  list<string>  $headers
     * @return array{0: array<string, int>, 1: list<string>, 2: list<string>} field => column, unknown headings, missing required columns
     */
    private function mapColumns(array $headers): array
    {
        $byName = [];
        foreach ($this->fields() as $field) {
            foreach ([$field->label, $field->key, ...$field->aliases] as $name) {
                $byName[ImportField::headerKey($name)] = $field->key;
            }
        }

        $columns = [];
        $unknown = [];
        foreach ($headers as $index => $header) {
            $key = ImportField::headerKey($header);
            if ($key === '') {
                continue;
            }
            $field = $byName[$key] ?? null;
            if ($field !== null && ! isset($columns[$field])) {
                $columns[$field] = $index;
            } else {
                $unknown[] = $header;
            }
        }
        $missing = [];
        foreach ($this->fields() as $field) {
            if ($field->required && ! isset($columns[$field->key])) {
                $missing[] = $field->label;
            }
        }

        return [$columns, $unknown, $missing];
    }

    /**
     * All customers of the organisation (archived ones too, so a row never makes a double), by e-mail and by name.
     *
     * @return array{0: array<string, Customer>, 1: array<string, list<Customer>>}
     */
    private function existing(): array
    {
        $byEmail = [];
        $byName = [];
        foreach (Customer::query()->select(Customer::COLUMNS)->with('account')->orderBy('id')->cursor() as $customer) {
            if ($customer->email !== null) {
                $byEmail[mb_strtolower($customer->email)] = $customer;
            }
            $byName[mb_strtolower($customer->name)][] = $customer;
        }

        return [$byEmail, $byName];
    }

    /**
     * @param  array<string, string>  $values  the cells by field
     * @param  array<string, Customer>  $byEmail
     * @param  array<string, list<Customer>>  $byName
     * @param  array<string, true>  $seenEmails
     * @param  array<string, true>  $seenNames
     * @return ImportRow
     */
    private function checkRow(int $line, array $values, bool $mayManage, array $byEmail, array $byName, array &$seenEmails, array &$seenNames): array
    {
        $problems = [];
        $name = (string) preg_replace('/\s+/u', ' ', trim($values['name'] ?? ''));
        $emailKey = CustomerRules::normalized('email', $values['email'] ?? '');

        $existing = null;
        $matchedBy = null;
        if ($emailKey !== '' && isset($byEmail[$emailKey])) {
            $existing = $byEmail[$emailKey];
            $matchedBy = 'e-mail';
        } elseif ($emailKey === '' && $name !== '') {
            $sameName = $byName[mb_strtolower($name)] ?? [];
            if (count($sameName) === 1) {
                $existing = $sameName[0];
                $matchedBy = 'naam';
            } elseif (count($sameName) > 1) {
                $problems[] = KlantenText::get('import_same_name');
            }
        }

        if ($emailKey !== '') {
            if (isset($seenEmails[$emailKey])) {
                $problems[] = KlantenText::get('import_email_twice');
            }
            $seenEmails[$emailKey] = true;
        } elseif ($existing === null && $name !== '') {
            if (isset($seenNames[mb_strtolower($name)])) {
                $problems[] = KlantenText::get('import_name_twice');
            }
            $seenNames[mb_strtolower($name)] = true;
        }

        [$wanted, $rowProblems] = $this->wantedValues($values, $name, $emailKey, $existing, $mayManage);
        array_push($problems, ...$rowProblems);

        if ($existing !== null) {
            if ($existing->isArchived()) {
                $problems[] = KlantenText::get('import_archived');
            }
            if (isset($wanted['email']) && $existing->user_id !== null && $wanted['email'] !== $existing->email) {
                if (! $mayManage) {
                    $problems[] = KlantenText::get('email_login_admin_only');
                } elseif (User::query()->where('email', $wanted['email'])->whereKeyNot($existing->user_id)->exists()) {
                    $problems[] = KlantenText::get('email_account_taken');
                }
            }
        }
        if ($problems === []) {
            $problems = $this->validationProblems($wanted, $existing);
        }

        return [
            'line' => $line, 'status' => CustomerImportPlan::UNCHANGED, 'name' => $name, 'email' => $emailKey, 'matched_by' => $matchedBy,
            'problems' => $problems, 'changes' => [], 'existing' => $existing, 'wanted' => $wanted,
        ];
    }

    /**
     * The values the row wants to set (filled cells only), in database form, and the problems found while reading them.
     *
     * @param  array<string, string>  $values
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function wantedValues(array $values, string $name, string $emailKey, ?Customer $existing, bool $mayManage): array
    {
        $problems = [];
        $wanted = [];
        if ($name !== '') {
            $wanted['name'] = $name;
        }
        foreach (['email' => $emailKey, 'phone' => trim($values['phone'] ?? ''), 'address' => str_replace("\r", '', trim($values['address'] ?? '')),
            'company_name' => trim($values['company_name'] ?? ''), 'kvk_number' => CustomerRules::normalized('kvk_number', $values['kvk_number'] ?? ''),
            'vat_number' => CustomerRules::normalized('vat_number', $values['vat_number'] ?? '')] as $field => $value) {
            if ($value !== '') {
                $wanted[$field] = $value;
            }
        }

        $days = trim($values['payment_days'] ?? '');
        if ($days !== '') {
            if (preg_match('/^\d{1,3}(?:[.,]0+)?$/', $days) === 1) {
                $wanted['payment_days'] = (int) $days;
            } else {
                $problems[] = KlantenText::get('import_days_invalid');
            }
        }

        $language = mb_strtolower(trim($values['document_language'] ?? ''));
        if ($language !== '') {
            $mapped = ['nl' => 'nl', 'nederlands' => 'nl', 'dutch' => 'nl', 'en' => 'en', 'engels' => 'en', 'english' => 'en'][$language] ?? null;
            if ($mapped === null) {
                $problems[] = KlantenText::get('import_language_invalid');
            } else {
                $wanted['document_language'] = $mapped;
            }
        }

        $group = mb_strtolower(trim($values['customer_group'] ?? ''));
        if ($group !== '' && ! in_array($group, Customer::GROUPS, true)) {
            $problems[] = KlantenText::get('import_group_invalid');
            $group = '';
        }
        $businessCells = array_intersect(self::BUSINESS_FIELDS, array_keys($wanted)) !== [];
        $becomesBusiness = $group === Customer::BUSINESS || ($group === '' && $businessCells);
        if ($becomesBusiness || ($existing?->isBusiness() === true && $businessCells)) {
            if (! $mayManage) {
                $problems[] = KlantenText::get('import_business_admin_only');
            }
            $wanted['customer_group'] = Customer::BUSINESS;
        } elseif ($group === Customer::PRIVATE && $existing?->isBusiness() === true) {
            $problems[] = KlantenText::get('import_stays_business');
        } elseif ($group === Customer::PRIVATE && $existing === null) {
            $wanted['customer_group'] = Customer::PRIVATE;
        }

        return [$wanted, $problems];
    }

    /**
     * The customer rules on the customer as it would be after the row, reported only for the fields the row sets
     * (and the company name, which a business customer needs).
     *
     * @param  array<string, mixed>  $wanted
     * @return list<string>
     */
    private function validationProblems(array $wanted, ?Customer $existing): array
    {
        $after = $existing === null
            ? ['customer_group' => Customer::PRIVATE, 'document_language' => 'nl']
            : $existing->only(Customer::COLUMNS);
        $after = [...$after, ...$wanted];

        $validator = Validator::make($after, $this->rules->for($existing?->id), $this->rules->messages());
        $problems = [];
        foreach ($validator->errors()->messages() as $field => $messages) {
            if (array_key_exists($field, $wanted) || $field === 'company_name' || $field === 'name') {
                array_push($problems, ...$messages);
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Checks the changed or new addresses with the BAG (all together) and replaces the text by the BAG's own text.
     * Then the changes of every row are worked out.
     *
     * @param  list<ImportRow>  $rows
     * @return list<ImportRow>
     */
    private function checkAddresses(array $rows): array
    {
        $texts = [];
        foreach ($rows as $index => $row) {
            $address = $row['wanted']['address'] ?? null;
            if ($row['problems'] === [] && is_string($address)
                && ($row['existing'] === null || AddressText::comparable($address) !== AddressText::comparable($row['existing']->address ?? ''))) {
                $texts[$index] = $address;
            }
        }

        $found = [];
        $unavailable = false;
        if ($texts !== []) {
            try {
                $found = $this->addresses->canonicalMany($texts);
            } catch (AddressUnavailable) {
                $unavailable = true;
            }
        }
        foreach ($rows as $index => $row) {
            if (isset($texts[$index])) {
                $canonical = $unavailable ? null : ($found[$index] ?? null);
                if ($unavailable) {
                    $row['problems'][] = KlantenText::get('import_address_unavailable');
                } elseif ($canonical === null) {
                    $row['problems'][] = KlantenText::get('import_address_wrong');
                } else {
                    $row['wanted']['address'] = $canonical->text();
                }
            }
            if ($row['existing'] !== null && $row['problems'] === []) {
                $row['changes'] = $this->changes($row['wanted'], $row['existing']);
            }
            $rows[$index] = $row;
        }

        return $rows;
    }

    /**
     * A value of the file or of a customer as text; anything that is not a scalar is empty.
     */
    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  array<string, mixed>  $wanted
     * @return list<array{field: string, label: string, from: string, to: string}>
     */
    private function changes(array $wanted, Customer $existing): array
    {
        $labels = ['name' => 'Naam', 'email' => 'E-mail', 'phone' => 'Telefoon', 'address' => 'Adres', 'company_name' => 'Bedrijfsnaam',
            'kvk_number' => 'KvK-nummer', 'vat_number' => 'Btw-nummer', 'customer_group' => 'Klantgroep', 'payment_days' => 'Betaaltermijn (dagen)',
            'document_language' => 'Documenttaal'];
        $changes = [];
        foreach ($labels as $field => $label) {
            if (! array_key_exists($field, $wanted)) {
                continue;
            }
            $from = $this->text($existing->getAttribute($field));
            $to = $this->text($wanted[$field]);
            if ($from !== $to) {
                $changes[] = ['field' => $field, 'label' => $label, 'from' => $from, 'to' => $to];
            }
        }

        return $changes;
    }
}
