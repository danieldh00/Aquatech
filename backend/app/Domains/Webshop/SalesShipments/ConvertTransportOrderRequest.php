<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/** Turns an answered price request into the order; `send` mails it at once. */
final class ConvertTransportOrderRequest extends FormRequest
{
    /** Mailing the carrier takes the same right as the send button of a transport order. */
    public function authorize(): bool
    {
        $user = $this->user();

        return ! $this->boolean('send') || ($user instanceof User && $user->hasRight('inkoop.versturen'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['send' => ['sometimes', 'boolean']];
    }
}
