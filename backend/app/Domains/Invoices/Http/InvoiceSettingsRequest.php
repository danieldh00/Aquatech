<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\InvoiceSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Facturen > Instellingen: numbering, payment term and texts, mail, webshop invoices, revenue categories and the
 * company details on the documents.
 */
final class InvoiceSettingsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'settings' => ['required', 'array'],
            'settings.prefix' => ['present', 'nullable', 'string', 'max:12', 'regex:/^[0-9A-Za-z._\/-]*$/'],
            'settings.payment_days' => ['required', 'integer', 'min:0', 'max:365'],
            'settings.payment_text' => ['nullable', 'string', 'max:1000'],
            'settings.footer' => ['nullable', 'string', 'max:1000'],
            'settings.auto_send' => ['required', 'boolean'],
            'settings.mail_subject' => ['nullable', 'string', 'max:200'],
            'settings.mail_text' => ['nullable', 'string', 'max:4000'],
            'settings.installation_mail_subject' => ['sometimes', 'nullable', 'string', 'max:200'],
            'settings.installation_mail_text' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'settings.web_orders' => ['required', 'boolean'],
            'settings.web_orders_finalize' => ['required', 'boolean'],
            'settings.supplement_pay_link_from_cents' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'settings.web_credit_on_approval' => ['required', 'boolean'],
            'settings.debtor_start' => ['required', 'integer', 'min:1', 'max:'.InvoiceSettings::MAX_DEBTOR_START],
            'settings.draft_on_done' => ['required', 'boolean'],
            'settings.categories' => ['nullable', 'array'],
            'settings.categories.*.name' => ['nullable', 'string', 'max:80'],
            'settings.categories.*.account' => ['nullable', 'string', 'max:20'],
            'profile' => ['required', 'array'],
            'profile.email' => ['nullable', 'email:rfc', 'max:200'],
        ];
        foreach (InvoiceSettings::PROFILE_FIELDS as $field => $length) {
            $rules['profile.'.$field] ??= ['nullable', 'string', 'max:'.$length];
        }

        return $rules;
    }
}
