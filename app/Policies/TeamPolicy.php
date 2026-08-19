<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

class TeamPolicy
{
    /**
     * Determine whether the user can manage the team's members.
     */
    public function manage(User $user, Team $team): bool
    {
        return $user->isAdmin() || $user->id === $team->created_by;
    }
}
