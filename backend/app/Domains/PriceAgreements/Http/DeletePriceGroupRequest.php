<?php

namespace App\Domains\PriceAgreements\Http;

use App\Domains\PriceAgreements\PriceAgreementText;
use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroups;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Deleting a price group: when customers are still in it, `move_to` says where they go (another group, or null for
 * no group = normal price). Without customers `move_to` is not needed.
 */
final class DeletePriceGroupRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['move_to' => ['sometimes', 'nullable', 'uuid']];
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
            $moveTo = $this->moveTo();
            if (! $group instanceof PriceGroup) {
                return;
            }
            $count = app(PriceGroups::class)->customerCount($group);
            if ($count > 0 && ! $this->has('move_to')) {
                $validator->errors()->add('move_to', PriceAgreementText::get('move_required', ['count' => $count]));

                return;
            }
            if ($moveTo === null) {
                return;
            }
            if ($moveTo === $group->id) {
                $validator->errors()->add('move_to', PriceAgreementText::get('move_same'));
            } elseif (! PriceGroup::query()->whereKey($moveTo)->exists()) {
                $validator->errors()->add('move_to', PriceAgreementText::get('group_unknown'));
            }
        }];
    }

    public function moveTo(): ?string
    {
        $value = $this->input('move_to');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
