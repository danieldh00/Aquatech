<?php

namespace App\Domains\Settings\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Domains\Settings\Spam\CaptchaVerifier;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/admin/captcha: stores the invisible captcha. A new secret is checked at the provider once (with a dummy
 * token); the answer says whether the provider knows it, but a wrong or unreachable answer does not block saving.
 * The audit never holds the secret.
 */
final class UpdateCaptchaController
{
    public function __invoke(UpdateCaptchaRequest $request, CaptchaSettings $settings, CaptchaVerifier $verifier, AuditLog $audit): JsonResponse
    {
        $config = $request->config();
        $secret = $request->secret();
        $check = $secret === null ? null : $verifier->checkSecret($config['provider'], $secret);
        $settings->save($config, $secret);
        /** @var User $actor */
        $actor = $request->user();
        $saved = $settings->config();
        $audit->record('captcha.updated', $actor->id, ['enabled' => $saved['enabled'], 'provider' => $saved['provider'], 'secret_changed' => $secret !== null]);

        return new JsonResponse(['captcha' => $settings->view(), 'secret_check' => $check]);
    }
}
