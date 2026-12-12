<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Spam\CaptchaSettings;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/admin/captcha: the invisible captcha of the public forms (never the secret, only whether it is set).
 */
final class ShowCaptchaController
{
    public function __invoke(CaptchaSettings $settings): JsonResponse
    {
        return new JsonResponse(['captcha' => $settings->view()]);
    }
}
