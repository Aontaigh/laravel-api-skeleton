<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Authorisation rules for Play Event endpoints.
 *
 * Listing is shared with Managers. Creating and importing a club export are
 * Admin only, the same split as `teams.list` and `teams.create`.
 */
final class PlayEventPolicy
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Whether the User may list Play Events.
     *
     * @param  User $user the authenticated User
     * @return bool true when the User holds `play-events.list`
     */
    public function viewAny(User $user): bool
    {
        return $user->can('play-events.list');
    }

    /**
     * Whether the User may record a Play Event.
     *
     * Requires `play-events.create`. Only Admins hold this permission.
     *
     * @param  User $user the authenticated User
     * @return bool true when the User may record a bet
     */
    public function create(User $user): bool
    {
        return $user->can('play-events.create');
    }

    /**
     * Whether the User may import a club export.
     *
     * Requires `play-events.import`. Only Admins hold this permission. The
     * Member does not upload a club export.
     *
     * @param  User $user the authenticated User
     * @return bool true when the User may import
     */
    public function import(User $user): bool
    {
        return $user->can('play-events.import');
    }
}
