<?php

namespace App\Domains\ServiceRequests\Http;

use App\Domains\Adres\AddressText;
use App\Domains\Adres\AddressVerifier;
use App\Domains\Adres\VerifiedAddress;
use App\Domains\Klanten\Customer;
use App\Domains\ServiceRequests\ServiceRequest;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new melding in the portal: kind, subject, description (a few words at least), address, contact details, a
 * preferred moment and optionally the installation (own work order) it is about. The address is one the customer
 * already has (customer card or own work order), or one the BAG knows exactly.
 */
final class CreateServiceRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(array_keys(ServiceRequest::KINDS))],
            'urgent' => ['nullable', 'boolean'],
            'subject' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'min:10', 'max:4000'],
            'address' => ['nullable', 'string', 'max:400', $this->knownOrVerified(...)],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'email', 'max:200'],
            'preferred' => ['nullable', 'string', 'max:300'],
            'installation_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array{kind: string, urgent: bool, subject: string, description: string, address: string, phone: string, email: string, preferred: string, installation_id: string|null}
     */
    public function fields(): array
    {
        return [
            'kind' => $this->string('kind')->toString(),
            'urgent' => $this->boolean('urgent'),
            'subject' => trim($this->string('subject')->toString()),
            'description' => trim(str_replace("\r", '', $this->string('description')->toString())),
            'address' => trim(str_replace("\r", '', $this->string('address')->toString())),
            'phone' => trim($this->string('phone')->toString()),
            'email' => trim($this->string('email')->toString()),
            'preferred' => trim($this->string('preferred')->toString()),
            'installation_id' => $this->filled('installation_id') ? $this->string('installation_id')->toString() : null,
        ];
    }

    /** An address the customer already has passes; any other address must be exactly a BAG address. */
    private function knownOrVerified(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }
        $text = AddressText::comparable(str_replace("\r", '', $value));
        $user = $this->user();
        $customer = $user instanceof User ? Customer::query()->select(['id', 'address'])->where('user_id', $user->id)->first() : null;
        if ($customer !== null) {
            $known = WorkOrder::query()->where('customer_id', $customer->id)->whereNull('deleted_at')->pluck('customer')
                ->map(static function (mixed $data): string {
                    $data = is_string($data) ? json_decode($data, true) : $data;

                    return is_array($data) && is_string($data['address'] ?? null) ? $data['address'] : '';
                })
                ->push($customer->address ?? '');
            foreach ($known as $address) {
                if ($address !== '' && AddressText::comparable($address) === $text) {
                    return;
                }
            }
        }
        (new VerifiedAddress(app(AddressVerifier::class)))->validate($attribute, $value, $fail);
    }
}
