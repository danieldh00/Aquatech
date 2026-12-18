<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceAgreementText;
use App\Domains\PriceAgreements\PriceGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The price group for a sign-up ("Indelen"); empty = business without a group (normal price).
 */
final class AssignSignUpRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['price_group_id' => ['present', 'nullable', 'uuid']];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $groupId = $this->priceGroupId();
            if (! $validator->errors()->has('price_group_id') && $groupId !== null && ! PriceGroup::query()->whereKey($groupId)->exists()) {
                $validator->errors()->add('price_group_id', PriceAgreementText::get('group_unknown'));
            }
        }];
    }

    public function priceGroupId(): ?string
    {
        $id = $this->input('price_group_id');

        return is_string($id) && $id !== '' ? $id : null;
    }
}
