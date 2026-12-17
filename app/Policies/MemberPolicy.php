<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Authorisation rules for Member endpoints.
 *
 * This slice has a list only. Cards do not change here, so there is no create,
 * update, or delete ability.
 */
final class MemberPolicy
{
    /*
    |--------------------------------------------------------------------------
    | Public
    |--------------------------------------------------------------------------
    */

    /**
     * Whether the User may list Members.
     *
     * @param  User $user the authenticated User
     * @return bool true when the User holds `members.list`
     */
    public function viewAny(User $user): bool
    {
        return $user->can('members.list');
    }
}
