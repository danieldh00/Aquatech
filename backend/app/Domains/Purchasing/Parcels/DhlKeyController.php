<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Beheer > Koppelingen > Track & trace (Melding: TAK-0649): the key of DHL. The key is never sent back.
 */
final class DhlKeyController
{
    public function __construct(private readonly DhlSettings $settings) {}

    public function show(): JsonResponse
    {
        return $this->view();
    }

    public function update(DhlKeyRequest $request, AuditLog $audit): JsonResponse
    {
        $key = $request->string('key')->trim()->toString();
        $this->settings->save($key);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('dhl_tracking.updated', $actor->id, ['key_set' => $key !== '']);
        if ($key !== '') {
            // The screen tests the key right away, and DHL takes one question per five seconds.
            FollowParcelsJob::dispatch()->delay(60);
        }

        return $this->view();
    }

    public function test(DhlUnifiedClient $client): JsonResponse
    {
        try {
            $client->check();
        } catch (CarrierError $error) {
            return new JsonResponse(['message' => $error->getMessage(), 'code' => $error->reason], 422);
        }

        return new JsonResponse(['ok' => true]);
    }

    private function view(): JsonResponse
    {
        return new JsonResponse(['key_set' => $this->settings->key() !== '']);
    }
}
