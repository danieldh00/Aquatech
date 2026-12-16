<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceAgreementText;
use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroups;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The name of a new or renamed price group: unique per organization, case-insensitive.
 */
final class PriceGroupRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:60']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'naam'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $group = $this->route('group');
            if (PriceGroups::nameTaken($this->name(), $group instanceof PriceGroup ? $group->id : null)) {
                $validator->errors()->add('name', PriceAgreementText::get('name_taken'));
            }
        }];
    }

    public function name(): string
    {
        return trim($this->string('name')->toString());
    }
}
