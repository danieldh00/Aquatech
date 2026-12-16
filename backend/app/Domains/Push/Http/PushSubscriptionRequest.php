<?php

namespace App\Domains\Push\Http;

use App\Domains\Push\PushDevices;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A phone that allowed push notifications (Melding: TAK-0146): the address of its push service and its two keys, as
 * the browser's PushSubscription gives them, plus a short name of the device.
 */
final class PushSubscriptionRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $removing = $this->isMethod('DELETE');

        return [
            'endpoint' => ['required', 'string', 'max:'.PushDevices::MAX_ENDPOINT, 'starts_with:https://'],
            'keys' => $removing ? ['prohibited'] : ['required', 'array:p256dh,auth'],
            'keys.p256dh' => $removing ? ['prohibited'] : ['required', 'string', 'max:120'],
            'keys.auth' => $removing ? ['prohibited'] : ['required', 'string', 'max:40'],
            'label' => ['sometimes', 'nullable', 'string', 'max:80'],
        ];
    }
}
