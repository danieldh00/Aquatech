<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\Endpoints;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;

/**
 * GET /api/oauth/authorize: the browser of the user arrives here from the AI app. Every parameter is one text value.
 * Input of the wrong shape cannot be trusted to send back to the app, so it goes to the consent screen with an error.
 */
final class AuthorizeRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $text = ['sometimes', 'string', 'max:2000'];

        return [
            'client_id' => ['required', 'string', 'max:4000'],
            'redirect_uri' => $text,
            'response_type' => $text,
            'code_challenge' => $text,
            'code_challenge_method' => $text,
            'state' => $text,
            'scope' => $text,
            'resource' => $text,
        ];
    }

    public function text(string $key): string
    {
        $value = $this->query($key);

        return is_string($value) ? $value : '';
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(self::toConsentError('ongeldig'));
    }

    /** The consent screen of the SPA with an error that cannot go back to the app. */
    public static function toConsentError(string $error): RedirectResponse
    {
        return new RedirectResponse(Endpoints::url(Endpoints::CONSENT_PATH).'?'.http_build_query(['fout' => $error]), 302, ['Cache-Control' => 'no-store']);
    }
}
