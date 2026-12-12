<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Domains\Team\TeamText;

/**
 * Checks the rights chosen for a role against the catalogue: known, not locked and fitting the kind of role.
 */
final class RoleRightsRule
{
    /**
     * @param  array<array-key, mixed>  $rights
     * @return string|null the Dutch message for the first right that is not allowed, null when all are fine
     */
    public static function problem(array $rights, string $kind): ?string
    {
        $allowed = Rights::forKind($kind);

        foreach ($rights as $right) {
            if (! is_string($right) || ! Rights::exists($right)) {
                return TeamText::get('right_unknown');
            }
            if (Rights::isLocked($right)) {
                return TeamText::get('right_locked', ['right' => Rights::label($right)]);
            }
            if (! in_array($right, $allowed, true)) {
                return TeamText::get('right_wrong_kind', ['right' => Rights::label($right)]);
            }
        }

        return null;
    }
}
