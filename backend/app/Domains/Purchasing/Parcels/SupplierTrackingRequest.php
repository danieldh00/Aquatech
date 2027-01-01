<?php

namespace App\Domains\Purchasing\Parcels;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The tracking links a supplier sends (Melding: TAK-0650): one to ten https links. The messages are English, as the page is.
 */
final class SupplierTrackingRequest extends FormRequest
{
    public const int MAX_LINKS = 10;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['links' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_LINKS], 'links.*' => ['required', 'string', 'max:'.TrackingLink::MAX]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'links.required' => 'Paste at least one tracking link.', 'links.max' => 'You can send at most '.self::MAX_LINKS.' parcels at once.', 'links.*' => 'Paste at least one tracking link.',
            'links.*.required' => 'Paste a tracking link.', 'links.*.string' => 'This is not a valid link.', 'links.*.max' => 'This link is too long.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->array('links') as $index => $link) {
                if (TrackingLink::clean(is_string($link) ? $link : '') === null) {
                    $validator->errors()->add('links.'.$index, 'This is not a valid link. It must start with https://');
                }
            }
        }];
    }

    /** @return list<string> */
    public function links(): array
    {
        $links = [];
        foreach ($this->array('links') as $link) {
            $links[] = (string) TrackingLink::clean(is_string($link) ? $link : '');
        }

        return array_values(array_unique($links));
    }
}
