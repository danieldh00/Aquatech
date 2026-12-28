<?php

namespace App\Domains\Klanten;

use App\Domains\Settings\Settings;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * How other domains (invoices, webshop orders) get a debtor: found by customer, webshop customer or match key, else
 * created with the next free number. Filled fields of the latest invoice update the debtor; links are only added.
 */
final class DebtorRegistry
{
    public function __construct(private readonly Tenancy $tenancy, private readonly Settings $settings) {}

    /**
     * @param  array<string, string|null>  $data  name, contact, address, email, phone and vat_number of the invoice
     * @param  'factuur'|'webshop'|'handmatig'  $source
     * @return Debtor|null null when there is nothing to recognise the debtor by
     */
    public function ensure(array $data, ?string $customerId = null, ?string $shopCustomerId = null, string $source = 'factuur'): ?Debtor
    {
        $clean = $this->clean($data);
        $key = Debtor::matchKey($clean['email'], $clean['name']);
        if ($key === null && $customerId === null && $shopCustomerId === null) {
            return null;
        }

        return DB::transaction(function () use ($clean, $key, $customerId, $shopCustomerId, $source): Debtor {
            // One writer at a time per organisation: the number is the highest plus one.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['debtors:'.$this->tenancy->id()]);

            $debtor = $this->find($key, $customerId, $shopCustomerId);
            if ($debtor === null) {
                $debtor = new Debtor;
                $debtor->forceFill([
                    ...$clean,
                    'name' => $clean['name'] ?? '',
                    'number' => $this->nextNumber(),
                    'match_key' => $key,
                    'customer_id' => $customerId,
                    'shop_customer_id' => $shopCustomerId,
                    'source' => $source,
                ])->save();

                return $debtor;
            }

            foreach ($clean as $field => $value) {
                if ($value !== null) {
                    $debtor->setAttribute($field, $value);
                }
            }
            $debtor->match_key = Debtor::matchKey($debtor->email, $debtor->name) ?? $debtor->match_key;
            $debtor->customer_id ??= $customerId;
            $debtor->shop_customer_id ??= $shopCustomerId;
            $debtor->save();

            return $debtor;
        });
    }

    /** The next free debtor number: the highest plus one, at least the first number of the invoice settings (default 1000). */
    public function nextNumber(): int
    {
        $highest = Debtor::query()->max('number');

        $start = $this->settings->array('invoicing')['debtor_start'] ?? null;
        $first = is_int($start) && $start > 0 ? $start : Debtor::FIRST_NUMBER;

        return max(is_numeric($highest) ? (int) $highest : 0, $first - 1) + 1;
    }

    private function find(?string $key, ?string $customerId, ?string $shopCustomerId): ?Debtor
    {
        $query = static fn () => Debtor::query()->select(Debtor::COLUMNS);

        if ($customerId !== null) {
            $found = $query()->where('customer_id', $customerId)->first();
            if ($found !== null) {
                return $found;
            }
        }
        if ($shopCustomerId !== null) {
            $found = $query()->where('shop_customer_id', $shopCustomerId)->first();
            if ($found !== null) {
                return $found;
            }
        }

        // Two customers can share a name (or a mailbox): the debtor of another customer is never the one of this customer. Without
        // a customer card a name alone says too little: it never points at the debtor of a customer (Melding: TAK-0531).
        return $key === null ? null : $query()->where('match_key', $key)
            ->when($customerId !== null || str_starts_with($key, 'n:'), static fn ($match) => $match->whereNull('customer_id'))->orderBy('number')->first();
    }

    /**
     * Known fields only, trimmed and cut to their length; empty becomes null.
     *
     * @param  array<string, string|null>  $data
     * @return array{name: string|null, contact: string|null, address: string|null, email: string|null, phone: string|null, vat_number: string|null}
     */
    private function clean(array $data): array
    {
        $email = $this->field($data, 'email', 200);

        return [
            'name' => $this->field($data, 'name', 200),
            'contact' => $this->field($data, 'contact', 200),
            'address' => $this->field($data, 'address', 400),
            'email' => $email === null ? null : mb_strtolower($email),
            'phone' => $this->field($data, 'phone', 40),
            'vat_number' => $this->field($data, 'vat_number', 30),
        ];
    }

    /**
     * @param  array<string, string|null>  $data
     */
    private function field(array $data, string $field, int $length): ?string
    {
        $value = trim(mb_substr((string) ($data[$field] ?? ''), 0, $length));

        return $value === '' ? null : $value;
    }
}
