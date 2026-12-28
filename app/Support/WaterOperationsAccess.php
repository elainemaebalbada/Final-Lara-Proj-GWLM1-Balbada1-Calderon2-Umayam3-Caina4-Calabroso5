<?php

namespace App\Support;

use App\Models\User;

final class WaterOperationsAccess
{
    public static function allows(
        ?User $user,
        string $permission
    ): bool {
        if (
            ! $user
            || ! $user->exists
            || ! $user->isActive()
            || $user->requiresPasswordChange()
        ) {
            return false;
        }

        return match ($permission) {
            'read' => $user->isAdmin()
                || $user->isTreasurer()
                || $user->isMeterReader(),

            'record' => $user->isAdmin()
                || $user->isMeterReader(),

            'administer' => $user->isAdmin(),

            default => false,
        };
    }
}
