<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\Sites\ServiceToken;
use App\Domains\Inquiries\Sites\ShopToken;
use App\Models\User;
use App\Support\ApiToken\HashedApiToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The token of a site for passing on aanvragen, in Beheer > Koppelingen > Websites: whether it is set, and a new one, shown once. */
final class SiteTokenController
{
    public function show(string $site): JsonResponse
    {
        return new JsonResponse(self::token($site)->status(), 200, ['Cache-Control' => 'no-store']);
    }

    public function store(Request $request, string $site, AuditLog $audit): JsonResponse
    {
        $token = self::token($site);
        $replaced = $token->status()['set'];
        $value = $token->generate();
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('aanvragen_token', $actor->id, ['site' => $site, 'vervangen' => $replaced]);

        return new JsonResponse(['token' => $value, ...$token->status()], 201, ['Cache-Control' => 'no-store']);
    }

    private static function token(string $site): HashedApiToken
    {
        return app($site === Inquiry::SHOP ? ShopToken::class : ServiceToken::class);
    }
}
