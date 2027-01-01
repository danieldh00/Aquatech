<?php

namespace App\Domains\Suppliers\Http;

use App\Domains\Suppliers\Supplier;
use App\Domains\Suppliers\SupplierCodes;
use App\Domains\Suppliers\SupplierContact;
use App\Domains\Suppliers\SupplierText;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A new or changed supplier with its contact persons (the list replaces the old one).
 */
final class SupplierRequest extends FormRequest
{
    private const int MAX_CENTS = 100_000_000_00;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $text = static fn (int $max): array => ['nullable', 'string', 'max:'.$max];

        // Country, currency and order e-mail are required for a new supplier; a changed one may not blank them.
        // Older suppliers without them stay valid until someone edits them with these fields.
        $mustHave = $this->isMethod('POST') ? ['required'] : ['sometimes', 'filled'];

        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => $text(20),
            'contact_name' => $text(120),
            'email' => ['nullable', 'string', 'email', 'max:160'],
            'order_email' => [...$mustHave, 'string', 'email', 'max:160'],
            'phone' => $text(40),
            'website' => $text(200),
            'address' => $text(200),
            'postal_code' => $text(12),
            'city' => $text(80),
            'country' => [...$mustHave, 'string', 'max:60'],
            'language' => ['nullable', 'string', Rule::in(Supplier::LANGUAGES)],
            'customer_no' => $text(40),
            'vat_no' => $text(20),
            'chamber_no' => $text(20),
            'iban' => ['nullable', 'string', 'max:34', 'regex:/^[A-Za-z]{2}[0-9]{2}[A-Za-z0-9 ]{8,30}$/'],
            'payment_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'min_order_amount_cents' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_CENTS],
            'franco_amount_cents' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_CENTS],
            'default_discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'pickup_address' => $text(300),
            'bank' => $text(100),
            'bic' => $text(20),
            'creditor_no' => $text(40),
            'currency' => [...$mustHave, 'string', 'regex:/^[A-Za-z]{3}$/'],
            'prepayment' => ['nullable', 'boolean'],
            'deposit_pct' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'production_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'transport_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'incoterm' => ['nullable', 'string', Rule::in(Supplier::INCOTERMS)],
            'discount_note' => $text(500),
            'notes' => $text(2000),
            'delivery_location_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('delivery_locations', 'id')->where('tenant_id', app(Tenancy::class)->id())->whereNull('archived_at')],
            'contacts' => ['nullable', 'array', 'max:20'],
            'contacts.*' => ['array:name,role,email,phone,mobile'],
            'contacts.*.name' => ['required', 'string', 'max:120'],
            'contacts.*.role' => ['required', 'string', Rule::in(array_keys(SupplierContact::ROLES))],
            'contacts.*.email' => ['nullable', 'string', 'email', 'max:160'],
            'contacts.*.phone' => ['nullable', 'string', 'max:40'],
            'contacts.*.mobile' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $current = $this->route('supplier');
                $query = Supplier::query()->whereRaw('lower(name) = ?', [Str::lower($this->name())]);
                if ($current instanceof Supplier) {
                    $query->whereKeyNot($current->id);
                }
                $taken = $query->exists();
                if ($taken) {
                    $validator->errors()->add('name', SupplierText::get('name_taken', ['name' => $this->name()]));
                }
                // A code is unique; an empty one is filled in with the next free number when the supplier is saved.
                $code = $this->string('code')->trim()->toString();
                if ($code !== '' && $this->user()?->hasRight('inkoop.volledig') === true && SupplierCodes::taken($code, $current instanceof Supplier ? $current->id : null)) {
                    $validator->errors()->add('code', SupplierText::get('code_taken'));
                }
            },
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    /**
     * The supplier fields, trimmed; empty texts become '' and empty numbers null.
     *
     * @return array<string, string|int|null>
     */
    public function values(): array
    {
        $numbers = ['payment_days', 'min_order_amount_cents', 'franco_amount_cents', 'production_days', 'transport_days'];
        $values = [];
        foreach (Supplier::FIELDS as $field) {
            if (in_array($field, $numbers, true)) {
                $values[$field] = $this->filled($field) ? $this->integer($field) : null;
            } elseif ($field === 'prepayment') {
                $values[$field] = $this->boolean($field) ? 1 : 0;
            } elseif ($field === 'default_discount_pct' || $field === 'deposit_pct') {
                $values[$field] = $this->filled($field) ? number_format((float) $this->string($field)->toString(), 2, '.', '') : null;
            } else {
                $values[$field] = $this->string($field)->trim()->toString();
            }
        }
        $values['name'] = $this->name();
        if ($this->has('delivery_location_id')) {
            $values['delivery_location_id'] = $this->filled('delivery_location_id') ? $this->string('delivery_location_id')->toString() : null;
        }
        if (($values['language'] ?? '') === '') {
            $values['language'] = null;
        }
        if (($values['country'] ?? '') === '') {
            $values['country'] = 'Nederland';
        }
        $values['currency'] = ($values['currency'] ?? '') === '' ? 'EUR' : Str::upper((string) $values['currency']);
        $values['iban'] = Str::upper(str_replace(' ', '', (string) ($values['iban'] ?? '')));

        return $values;
    }

    /**
     * The contact persons in the order given.
     *
     * @return list<array{name: string, role: string, email: string, phone: string, mobile: string, sort: int}>
     */
    public function contacts(): array
    {
        $contacts = [];
        foreach (array_values($this->array('contacts')) as $index => $contact) {
            if (! is_array($contact)) {
                continue;
            }
            $contacts[] = [
                'name' => trim(self::text($contact['name'] ?? '')),
                'role' => self::text($contact['role'] ?? 'overig'),
                'email' => trim(self::text($contact['email'] ?? '')),
                'phone' => trim(self::text($contact['phone'] ?? '')),
                'mobile' => trim(self::text($contact['mobile'] ?? '')),
                'sort' => $index,
            ];
        }

        return $contacts;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
