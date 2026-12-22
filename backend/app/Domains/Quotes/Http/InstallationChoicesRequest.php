<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Installation\InstallationInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The choice fields of a template or post, and the customer whose prices apply (Melding: TAK-0367).
 *
 * @phpstan-import-type Choice from InstallationInput
 */
final class InstallationChoicesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [];
        foreach (QuoteRequest::choiceRules('fields') as $name => $rule) {
            $rules[substr($name, strlen('fields.'))] = $rule;
        }

        return [...$rules, 'choices' => ['required', 'array', 'max:'.InstallationInput::MAX_CHOICES], 'customer_id' => ['nullable', 'uuid']];
    }

    /**
     * @return list<Choice>
     */
    public function choices(): array
    {
        return InstallationInput::choices($this->validated('choices'));
    }

    /** The field the time depends on; the first one when none is named, as in a post. */
    public function timeChoice(): ?string
    {
        $keys = array_column($this->choices(), 'key');
        $asked = $this->string('time_choice')->toString();

        return in_array($asked, $keys, true) ? $asked : ($keys[0] ?? null);
    }

    public function customerId(): ?string
    {
        return $this->filled('customer_id') ? $this->string('customer_id')->toString() : null;
    }
}
