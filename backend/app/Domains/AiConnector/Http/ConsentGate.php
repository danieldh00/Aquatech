<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\ConnectorSwitch;
use App\Domains\AiConnector\GrantUser;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Who may give consent: the connection is switched on, and the user has an own, active staff account (never a
 * customer). Checked before the request is looked up, so a refused user never learns whether it exists.
 */
final class ConsentGate
{
    public function __construct(private readonly ConnectorSwitch $switch) {}

    public function refuse(User $user): ?JsonResponse
    {
        if (! $this->switch->isOn()) {
            return new JsonResponse(['message' => __('ai_connector.off'), 'code' => 'connector_off'], 403);
        }
        if (! GrantUser::mayConnect($user)) {
            return new JsonResponse(['message' => __('ai_connector.staff_only'), 'code' => 'connector_not_allowed'], 403);
        }

        return null;
    }
}
