<?php

namespace App\Domains\Planner\Http\Drawing;

use App\Domains\Planner\Http\Drawing\SubmitDrawingController as Submit;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Settings\Modules;
use Illuminate\Http\JsonResponse;

/**
 * Whether a visitor without an account can submit a drawing (module `tekening-indienen`), with the company name and
 * the field limits for the form of the planner. The new stack has no captcha (ADR 0078).
 */
final class ShowDrawingFormController
{
    public function __invoke(Modules $modules, CompanyProfile $company): JsonResponse
    {
        if (! $modules->isOn('tekening-indienen')) {
            return new JsonResponse(['enabled' => false], 200, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse(['enabled' => true, 'company' => $company->get()['name'], 'limits' => Submit::LIMITS, 'captcha' => null], 200, ['Cache-Control' => 'no-store']);
    }
}
