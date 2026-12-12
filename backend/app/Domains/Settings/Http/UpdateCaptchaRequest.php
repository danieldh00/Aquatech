<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Spam\CaptchaSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The invisible captcha (ADR 0121). The secret is optional: empty keeps the stored one. Switching on needs a site key
 * that fits the provider and a secret (new or stored).
 *
 * @phpstan-import-type CaptchaConfig from CaptchaSettings
 */
final class UpdateCaptchaRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'provider' => ['required', 'string', Rule::in(CaptchaSettings::PROVIDERS)],
            'site_key' => ['present', 'nullable', 'string', 'max:100'],
            'secret' => ['sometimes', 'nullable', 'string', 'min:20', 'max:200'],
            'min_score' => ['required', 'numeric', 'min:0.1', 'max:0.9'],
            'on_unreachable' => ['required', 'string', Rule::in(['allow', 'block'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['site_key' => 'sitesleutel', 'secret' => 'geheime sleutel', 'min_score' => 'minimumscore', 'on_unreachable' => 'gedrag bij storing'];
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
            $provider = $this->string('provider')->value();
            $siteKey = $this->string('site_key')->trim()->value();
            if ($siteKey !== '' && preg_match(CaptchaSettings::SITE_KEY_PATTERNS[$provider], $siteKey) !== 1) {
                $validator->errors()->add('site_key', $provider === CaptchaSettings::TURNSTILE
                    ? 'Een sitesleutel van Cloudflare Turnstile begint met 0x.'
                    : 'Een sitesleutel van reCAPTCHA begint met 6L en is 40 tekens lang.');
            }
            if (! $this->boolean('enabled')) {
                return;
            }
            if ($siteKey === '') {
                $validator->errors()->add('site_key', 'Vul de sitesleutel in om de captcha aan te zetten.');
            }
            $settings = app(CaptchaSettings::class);
            $keepsSecret = $settings->secret() !== '' && $settings->config()['provider'] === $provider;
            if ($this->secret() === null && ! $keepsSecret) {
                $validator->errors()->add('secret', 'Vul de geheime sleutel in om de captcha aan te zetten.');
            }
        }];
    }

    /**
     * @return CaptchaConfig
     */
    public function config(): array
    {
        return [
            'enabled' => $this->boolean('enabled'),
            'provider' => $this->string('provider')->value(),
            'site_key' => $this->string('site_key')->trim()->value(),
            'min_score' => $this->float('min_score'),
            'on_unreachable' => $this->string('on_unreachable')->value(),
        ];
    }

    public function secret(): ?string
    {
        $secret = $this->input('secret');

        return is_string($secret) && trim($secret) !== '' ? trim($secret) : null;
    }
}
