<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Authorisation rules for Play Event import audit rows.
 *
 * Listing the audit is a read, shared with Managers. Starting an import is
 * authorised on `PlayEvent`, not here.
 */
final class PlayEventImportPolicy
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Whether the User may list import rows.
     *
     * @param  User $user the authenticated User
     * @return bool true when the User holds `play-event-imports.list`
     */
    public function viewAny(User $user): bool
    {
        return $user->can('play-event-imports.list');
    }
}
