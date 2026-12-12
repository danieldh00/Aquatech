<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Who started something, for the log of the connection: by hand, with the name of the user.
 */
final class Origin
{
    /**
     * @return array{source: string, actor: string}
     */
    public static function of(Request $request): array
    {
        $user = $request->user();

        return ['source' => 'handmatig', 'actor' => $user instanceof User ? $user->name : ''];
    }

    public static function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
