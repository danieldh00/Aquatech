<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Invoices\Http\InvoiceRequest;
use Illuminate\Foundation\Http\FormRequest;

/** The number of units of a template on a quote, and the customer whose prices apply. */
final class InstallationTemplatePostRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['quantity' => ['required', 'string', 'regex:'.InvoiceRequest::QUANTITY], 'customer_id' => ['nullable', 'uuid']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['quantity' => 'aantal'];
    }

    public function quantityHundredths(): int
    {
        return max(0, InvoiceRequest::hundredths($this->string('quantity')->toString()));
    }

    public function customerId(): ?string
    {
        return $this->filled('customer_id') ? $this->string('customer_id')->toString() : null;
    }
}
