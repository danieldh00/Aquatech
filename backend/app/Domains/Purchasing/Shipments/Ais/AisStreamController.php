<?php

namespace App\Domains\Purchasing\Shipments\Ais;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beheer > Koppelingen > Scheepsvolging (TAK-0088): show and store the aisstream.io connection, and test the key.
 * The key never comes back; the audit never holds it.
 */
final class AisStreamController
{
    public function show(AisSettings $settings): JsonResponse
    {
        return new JsonResponse(['ais' => $settings->view()]);
    }

    public function update(Request $request, AisSettings $settings, AuditLog $audit): JsonResponse
    {
        $input = $request->validate(['enabled' => ['required', 'boolean'], 'api_key' => ['sometimes', 'nullable', 'string', 'max:200']]);
        $key = is_string($input['api_key'] ?? null) ? $input['api_key'] : null;
        $settings->save($input['enabled'] === true, $key);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('ais.updated', $actor->id, ['enabled' => $input['enabled'] === true, 'key_changed' => $key !== null && trim($key) !== '']);

        return new JsonResponse(['ais' => $settings->view()]);
    }

    /** Opens the feed for a few seconds: a refused key comes back as a readable error. */
    public function test(AisSettings $settings, AisFeed $feed): JsonResponse
    {
        if ($settings->apiKey() === '') {
            return new JsonResponse(['ok' => false, 'message' => 'Vul eerst een API-sleutel in en sla op.']);
        }
        $error = $feed->listen($settings->apiKey(), [], 4, static fn (array $message): bool => true);

        return new JsonResponse($error === null
            ? ['ok' => true, 'message' => 'Verbinding met aisstream.io werkt.']
            : ['ok' => false, 'message' => $error === 'Api Key Is Not Valid' ? 'aisstream.io weigerde de sleutel.' : $error]);
    }
}
