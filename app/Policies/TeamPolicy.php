<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

class TeamPolicy
{
    /**
     * Determine whether the user can create teams. Being in a team lets people upload and
     * approve, so only admins decide who's in one.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Determine whether the user can manage the team and its members.
     */
    public function manage(User $user, Team $team): bool
    {
        return $user->isAdmin();
    }
}
