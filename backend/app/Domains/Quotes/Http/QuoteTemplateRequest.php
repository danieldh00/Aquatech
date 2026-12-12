<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Invoices\Http\InvoiceRequest;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One quote template as the editor saves it (ADR 0112): a name, the texts and the standard lines. A template needs
 * a name and at least one text or one line; the same name replaces the existing template.
 */
final class QuoteTemplateRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'template' => ['required', 'array:id,name,intro,terms,lines'],
            'template.id' => ['nullable', 'string', 'max:40'],
            'template.name' => ['required', 'string', 'max:80'],
            'template.intro' => ['nullable', 'string', 'max:4000'],
            'template.terms' => ['nullable', 'string', 'max:6000'],
            'template.lines' => ['nullable', 'array', 'max:'.QuoteTemplates::MAX_LINES],
            'template.lines.*' => ['array:key,article_id,code,description,quantity,unit,unit_price_cents,vat_rate,section,optional,selected,note,note_checked'],
            'template.lines.*.code' => ['nullable', 'string', 'max:40'],
            'template.lines.*.description' => ['required', 'string', 'max:500'],
            'template.lines.*.quantity' => ['required', 'regex:'.InvoiceRequest::QUANTITY],
            'template.lines.*.unit' => ['nullable', 'string', 'max:12'],
            'template.lines.*.unit_price_cents' => ['required', 'integer', 'min:-1000000000', 'max:1000000000'],
            'template.lines.*.vat_rate' => ['required', 'integer', Rule::in(InvoiceMath::VAT_RATES)],
            'template.lines.*.section' => ['required', Rule::in(array_keys(Quote::SECTIONS))],
            'template.lines.*.optional' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'template.lines.max' => 'Een sjabloon kan hoogstens '.QuoteTemplates::MAX_LINES.' regels hebben; haal er een paar weg of splits het in twee sjablonen.',
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function template(): array
    {
        $template = $this->validated('template');

        return is_array($template) ? $template : [];
    }
}
