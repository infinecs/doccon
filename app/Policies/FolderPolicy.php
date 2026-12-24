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
     * Admins, and the owner while they're in the folder's team. A folder without a team
     * stays its owner's, so they can still tidy it away.
     */
    protected function owns(User $user, Folder $folder): bool
    {
        return $user->isAdmin()
            || ($user->id === $folder->user_id && ($folder->teamFolder() === null || $folder->isInTeamOf($user)));
    }

    /**
     * Determine whether the user can manage the folder's access list.
     */
    public function manage(User $user, Folder $folder): bool
    {
        return $this->owns($user, $folder);
    }

    /**
     * Determine whether the user can choose which team the folder belongs to.
     */
    public function assignTeam(User $user, Folder $folder): bool
    {
        return $user->isAdmin() && $folder->parent_id === null;
    }

    /**
     * Determine whether the user can set how often the documents in the folder are
     * reviewed: whoever approves them.
     */
    public function setReviewPeriod(User $user, Folder $folder): bool
    {
        return $folder->userCanApprove($user);
    }

    /**
     * Determine whether the user can create subfolders or upload files into the folder.
     */
    public function contribute(User $user, Folder $folder): bool
    {
        return $folder->userCanEdit($user);
    }

    /**
     * Determine whether the user can delete the folder.
     */
    public function delete(User $user, Folder $folder): bool
    {
        return $this->owns($user, $folder);
    }

    /**
     * Determine whether the user can download a zip of the folder's contents.
     */
    public function download(User $user, Folder $folder): bool
    {
        return $folder->userCanDownload($user);
    }

    /**
     * Determine whether the user can favorite/pin the folder for themselves.
     */
    public function flag(User $user, Folder $folder): bool
    {
        return $folder->userHasAccess($user);
    }

    /**
     * Determine whether the user can create or revoke public share links for the folder:
     * admins, and approvers in their own teams.
     */
    public function share(User $user, Folder $folder): bool
    {
        return $user->isAdmin()
            || ($user->isApprover() && $folder->isInTeamOf($user) && $folder->userHasAccess($user));
    }

    /**
     * Determine whether the user can move, rename, or recolor the folder.
     */
    public function organize(User $user, Folder $folder): bool
    {
        return $this->owns($user, $folder);
    }

    /**
     * Determine whether the user can duplicate the folder in place, which adds a
     * subfolder to its parent.
     */
    public function duplicate(User $user, Folder $folder): bool
    {
        return $this->organize($user, $folder)
            && ($folder->parent ? $folder->parent->userCanEdit($user) : ($user->isAdmin() || $folder->isInTeamOf($user)));
    }
}
