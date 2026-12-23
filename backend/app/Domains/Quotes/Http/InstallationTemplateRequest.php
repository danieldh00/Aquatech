<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Quotes\Installation\InstallationTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One installation template; quantities of the parts are per unit of the template (Melding: TAK-0361). */
final class InstallationTemplateRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'template' => ['required', 'array:id,name,kind,unit,unit_minutes_hundredths,unit_amount_cents,parts,choices,time_choice,show_contents'],
            'template.id' => ['nullable', 'string', 'max:40'],
            'template.name' => ['required', 'string', 'max:120'],
            'template.kind' => ['required', Rule::in(['materiaal_werk', 'werk'])],
            'template.unit' => ['required', Rule::in(InstallationTemplates::UNITS)],
            'template.unit_minutes_hundredths' => ['nullable', 'integer', 'min:0', 'max:'.InstallationInput::MAX_MINUTES],
            'template.unit_amount_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'template.show_contents' => ['nullable', 'boolean:strict'],
            ...QuoteRequest::partRules('template.parts', InstallationTemplates::MAX_PARTS),
            ...QuoteRequest::choiceRules('template'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['template.name' => 'naam', 'template.unit' => 'eenheid', 'template.parts.*.description' => 'omschrijving', 'template.parts.*.quantity' => 'aantal', 'template.choices.*.name' => 'naam van de keuze'];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function template(): array
    {
        $template = $this->validated('template');

        return is_array($template) ? [...$template, 'parts' => QuoteRequest::parts($template['parts'] ?? null)] : [];
    }
}
