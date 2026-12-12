<?php

namespace App\Domains\Planner\Http\Drawing;

use App\Domains\Planner\Http\Drawing\SubmitDrawingController as Submit;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Spam\CaptchaSettings;
use Illuminate\Http\JsonResponse;

/**
 * Whether a visitor without an account can submit a drawing (module `tekening-indienen`), with the company name and
 * the field limits for the form of the planner, and the site key of the invisible captcha while it is active (ADR 0121).
 */
final class ShowDrawingFormController
{
    public function __invoke(Modules $modules, CompanyProfile $company, CaptchaSettings $captcha): JsonResponse
    {
        if (! $modules->isOn('tekening-indienen')) {
            return new JsonResponse(['enabled' => false], 200, ['Cache-Control' => 'no-store']);
        }

        $public = $captcha->publicView();
        // The planner reads `captcha.siteKey` (code of the old app); the provider follows from the key.
        $captchaView = $public === null ? null : ['siteKey' => $public['site_key'], 'provider' => $public['provider']];

        return new JsonResponse(['enabled' => true, 'company' => $company->get()['name'], 'limits' => Submit::LIMITS, 'captcha' => $captchaView], 200, ['Cache-Control' => 'no-store']);
    }
}
