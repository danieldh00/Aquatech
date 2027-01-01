<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Beheer > Koppelingen > Track & trace (Melding: TAK-0649): the key of 17TRACK. The key is never sent back.
 */
final class SeventeenTrackController
{
    public function __construct(private readonly SeventeenTrackSettings $settings) {}

    public function show(): JsonResponse
    {
        return $this->view();
    }

    public function update(SeventeenTrackRequest $request, AuditLog $audit): JsonResponse
    {
        $key = $request->string('key')->trim()->toString();
        $this->settings->save($key);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('seventeen_track.updated', $actor->id, ['key_set' => $key !== '']);
        if ($key !== '') {
            FollowParcelsJob::dispatch();
        }

        return $this->view();
    }

    public function test(Request $request, SeventeenTrackClient $client): JsonResponse
    {
        try {
            return new JsonResponse($client->quota());
        } catch (SeventeenTrackError $error) {
            return new JsonResponse(['message' => $error->getMessage(), 'code' => $error->reason], 422);
        }
    }

    private function view(): JsonResponse
    {
        return new JsonResponse(['key_set' => $this->settings->key() !== '']);
    }
}
