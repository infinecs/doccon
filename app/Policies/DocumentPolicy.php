<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

class DocumentPolicy
{
    /**
     * Determine whether the user can view/download the document.
     */
    public function view(User $user, Document $document): bool
    {
        if ($document->user_id === $user->id || $user->isAdmin()) {
            return true;
        }

        if ($document->folder && ! $document->folder->userHasAccess($user)) {
            return false;
        }

        if ($document->isApproved()) {
            return true;
        }

        return $document->folder
            ? $document->folder->userCanApprove($user)
            : $user->canApprove();
    }

    /**
     * Determine whether the user can delete the document.
     */
    public function delete(User $user, Document $document): bool
    {
        return $document->user_id === $user->id || $user->isAdmin();
    }

    /**
     * Determine whether the user can approve or reject the document.
     */
    public function review(User $user, Document $document): bool
    {
        if ($document->user_id === $user->id) {
            return false;
        }

        return $document->folder
            ? $document->folder->userCanApprove($user)
            : $user->canApprove();
    }
}
