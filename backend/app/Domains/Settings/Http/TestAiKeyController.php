<?php

namespace App\Domains\Settings\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\Settings;
use App\Domains\Settings\SettingsText;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/admin/settings/test-ai ("Sleutel testen"): asks the AI service for the chosen model with the stored key.
 * That call reads model data only, so it costs nothing and sends no organisation data. The key never leaves the server.
 */
final class TestAiKeyController
{
    private const string URL = 'https://api.anthropic.com/v1/models/';

    private const string VERSION = '2023-06-01';

    private const int TIMEOUT_SECONDS = 15;

    public function __invoke(Request $request, Settings $settings, AuditLog $audit): JsonResponse
    {
        $apiKey = $settings->string('anthropicApiKey');
        if ($apiKey === '') {
            throw ValidationException::withMessages(['anthropicApiKey' => [SettingsText::get('ai_test_no_key')]]);
        }
        $model = $settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;

        try {
            $response = Http::withHeaders(['x-api-key' => $apiKey, 'anthropic-version' => self::VERSION])
                ->acceptJson()->timeout(self::TIMEOUT_SECONDS)->withoutRedirecting()->get(self::URL.rawurlencode($model));
        } catch (ConnectionException) {
            return new JsonResponse(['message' => SettingsText::get('ai_test_unreachable')], 503);
        }

        $status = $response->status();
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('ai.key_tested', $actor->id, ['model' => $model, 'status' => $status]);

        // A refused key is shown at the key field; the model is a choice made elsewhere on the same screen.
        return match (true) {
            $response->successful() => new JsonResponse(['model' => $model]),
            $status === 401 => throw ValidationException::withMessages(['anthropicApiKey' => [SettingsText::get('ai_test_refused')]]),
            $status === 403 => throw ValidationException::withMessages(['anthropicApiKey' => [SettingsText::get('ai_test_forbidden')]]),
            $status === 404 => throw ValidationException::withMessages(['aiModel' => [SettingsText::get('ai_test_model')]]),
            default => new JsonResponse(['message' => SettingsText::get('ai_test_unreachable')], 503),
        };
    }
}
