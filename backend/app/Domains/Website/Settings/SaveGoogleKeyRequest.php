<?php

namespace App\Domains\Website\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/** The content of the key file of a service account of Google, as the browser read it. */
final class SaveGoogleKeyRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['key' => ['required', 'string', 'max:20000']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['key' => 'sleutelbestand'];
    }

    /** @return array{email: string, key: string} Nothing else of the file is used: an address in it could send the key elsewhere. */
    public function account(): array
    {
        $content = json_decode($this->string('key')->toString(), true);
        $email = is_array($content) ? ($content['client_email'] ?? null) : null;
        $key = is_array($content) ? ($content['private_key'] ?? null) : null;
        if (! is_string($email) || ! is_string($key)
            || preg_match('/^[a-z0-9-]+@[a-z0-9.-]+\.gserviceaccount\.com$/D', $email) !== 1
            || ! str_starts_with($key, '-----BEGIN PRIVATE KEY-----')) {
            throw ValidationException::withMessages(['key' => 'Dit is geen sleutelbestand van een serviceaccount van Google.']);
        }

        return ['email' => $email, 'key' => $key];
    }
}
