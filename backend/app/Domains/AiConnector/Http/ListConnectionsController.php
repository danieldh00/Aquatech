<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\ConnectorSwitch;
use App\Domains\AiConnector\Endpoints;
use App\Domains\AiConnector\GrantUser;
use App\Domains\AiConnector\OAuthGrant;
use App\Domains\AiConnector\Scopes;
use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * The screen AI-koppeling: the user's own connected apps, or with `all` (right beheer) those of everyone, plus
 * whether this user can connect and the address to give the AI app.
 */
final class ListConnectionsController
{
    private const int LIMIT = 100;

    public function __invoke(ListConnectionsRequest $request, ConnectorSwitch $switch): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $all = $request->wantsAll();
        if ($all && ! $user->hasRight(Rights::MANAGE)) {
            return new JsonResponse(['message' => __('team.forbidden'), 'code' => 'forbidden'], 403);
        }

        $query = OAuthGrant::query()->active()
            ->select(['id', 'user_id', 'client_name', 'redirect_uri', 'scopes', 'created_at', 'last_used_at', 'expires_at', 'refresh_expires_at'])
            ->orderByDesc('created_at')->orderByDesc('id')->limit(self::LIMIT);
        if ($all) {
            $query->with('user:id,name');
        } else {
            $query->where('user_id', $user->id);
        }

        $data = [];
        foreach ($query->get() as $grant) {
            $data[] = ConnectionData::from($grant, $all);
        }

        return new JsonResponse([
            'data' => $data,
            'available' => $switch->isOn() && GrantUser::mayConnect($user) && Scopes::allowedFor($user, Scopes::keys()) !== [],
            'url' => Endpoints::resource(),
            'can_manage_all' => $user->hasRight(Rights::MANAGE),
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
