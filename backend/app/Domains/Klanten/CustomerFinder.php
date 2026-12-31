<?php

namespace App\Domains\Klanten;

use App\Domains\Team\SensitiveData;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Customer search for other domains (Offertes): active customers with every search word in name, company, e-mail,
 * phone or address, as plain arrays (ADR 0022, modulegrenzen). The VAT number only counts as checked when the last
 * VIES check called it valid.
 *
 * @phpstan-type FoundCustomer array{id: string, name: string, company_name: string|null, email: string|null, phone: string|null, address: string|null, payment_days: int|null, language: string, vat_number: string|null, vat_valid: bool, quote_kind: string}
 */
final class CustomerFinder
{
    private const array SEARCHED = ['name', 'company_name', 'email', 'phone', 'address'];

    /**
     * @return list<FoundCustomer>
     */
    public function search(string $search, int $limit, ?User $user): array
    {
        $columns = SensitiveData::searchable(self::SEARCHED, $user);
        $query = self::active();
        foreach (array_slice(preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 8) as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $query->where(static function ($match) use ($pattern, $columns): void {
                foreach ($columns as $column) {
                    $match->orWhereLike($column, $pattern);
                }
            });
        }
        $found = [];
        foreach ($query->orderByRaw('lower(name)')->orderBy('id')->limit($limit)->get() as $customer) {
            $found[] = self::row($customer);
        }

        return $found;
    }

    /**
     * One active customer, or null.
     *
     * @return FoundCustomer|null
     */
    public function find(string $id): ?array
    {
        $customer = self::active()->find($id);

        return $customer === null ? null : self::row($customer);
    }

    /** The active customer with this e-mail address (at most one per organisation), or null. */
    public function idByEmail(string $email): ?string
    {
        return self::active()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first()?->id;
    }

    /**
     * @return Builder<Customer>
     */
    private static function active(): Builder
    {
        return Customer::query()
            ->select(['id', 'name', 'company_name', 'email', 'phone', 'address', 'payment_days', 'document_language', 'vat_number', 'vat_status', 'quote_kind'])
            ->whereNull('archived_at')
            ->whereNull('anonymized_at');
    }

    /**
     * @return FoundCustomer
     */
    private static function row(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'company_name' => $customer->company_name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'payment_days' => $customer->payment_days,
            'language' => $customer->document_language,
            'quote_kind' => $customer->quote_kind,
            'vat_number' => $customer->vat_number,
            'vat_valid' => $customer->vat_number !== null && $customer->vat_status === VatCheckResult::VALID,
        ];
    }
}
