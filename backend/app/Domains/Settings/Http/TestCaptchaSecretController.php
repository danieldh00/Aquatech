<?php

namespace App\Domains\Settings\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Domains\Settings\Spam\CaptchaVerifier;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/admin/captcha/test ("Sleutel testen"): asks the provider whether it knows the stored secret (dummy token,
 * nothing stored). Answer: ok, invalid, unreachable, or not_set when no secret is stored yet.
 */
final class TestCaptchaSecretController
{
    public function __invoke(Request $request, CaptchaSettings $settings, CaptchaVerifier $verifier, AuditLog $audit): JsonResponse
    {
        $secret = $settings->secret();
        $result = $secret === '' ? 'not_set' : $verifier->checkSecret($settings->config()['provider'], $secret);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('captcha.secret_tested', $actor->id, ['result' => $result]);

        return new JsonResponse(['result' => $result]);
    }
}
