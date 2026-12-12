<?php

namespace App\Domains\AiConnector\Http;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Input of an endpoint that AI apps call (token, revoke, register). Every parameter is one text value; a wrong shape
 * gets the OAuth error 400 instead of Laravel's 422, because that is what the apps understand.
 */
abstract class OAuthFormRequest extends FormRequest
{
    /** The OAuth error code for input that does not validate. */
    protected string $errorCode = 'invalid_request';

    public function text(string $key): string
    {
        $value = $this->input($key);

        return is_string($value) ? $value : '';
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(OAuthError::json(400, $this->errorCode, 'Het verzoek is onvolledig of ongeldig.'));
    }
}
