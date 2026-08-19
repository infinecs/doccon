<?php

namespace App\Policies;

use App\Models\Folder;
use App\Models\User;

class FolderPolicy
{
    /**
     * Determine whether the user can view the folder's contents.
     */
    public function view(User $user, Folder $folder): bool
    {
        return $folder->userHasAccess($user);
    }

    /**
     * Determine whether the user can manage the folder's approvers/members.
     */
    public function manage(User $user, Folder $folder): bool
    {
        return $user->isAdmin() || $user->id === $folder->user_id;
    }

    /**
     * Determine whether the user can delete the folder.
     */
    public function delete(User $user, Folder $folder): bool
    {
        return $user->isAdmin() || $user->id === $folder->user_id;
    }
}
