<?php

namespace App\Domains\Auth\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\OwnerSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * First-start screen: creates the owner with the one-time setup code. Closed (404) once any account exists or
 * when the server has no setup code. A wrong code is refused and audited; the route has a strict rate limit.
 * 2FA is set up at the first sign-in (mandatory for the owner).
 */
final class StoreSetupController
{
    public function __invoke(StoreSetupRequest $request, OwnerSetup $setup, AuditLog $audit): JsonResponse
    {
        if (! $setup->isOpen() || ! $setup->codeConfigured()) {
            abort(Response::HTTP_NOT_FOUND);
        }
        if (! $setup->codeMatches($request->string('code')->toString())) {
            $audit->record('owner.setup_refused', null, ['reason' => 'wrong_code']);
            throw ValidationException::withMessages(['code' => __('auth.setup_wrong_code')]);
        }

        $user = $setup->create(
            $request->string('name')->trim()->toString(),
            mb_strtolower($request->string('email')->trim()->toString()),
            $request->string('password')->toString(),
            'setup',
        );
        if ($user === null) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return response()->json(['data' => ['created' => true]], Response::HTTP_CREATED);
    }
}
