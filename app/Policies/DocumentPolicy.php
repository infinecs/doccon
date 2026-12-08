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

    /**
     * Determine whether the user can favorite/pin the document for themselves.
     */
    public function flag(User $user, Document $document): bool
    {
        return $this->view($user, $document);
    }

    /**
     * Determine whether the user can comment on the document.
     */
    public function comment(User $user, Document $document): bool
    {
        return $this->view($user, $document);
    }

    /**
     * Determine whether the user can add or remove tags on the document.
     */
    public function tag(User $user, Document $document): bool
    {
        return $this->view($user, $document);
    }

    /**
     * Determine whether the user can move, copy, or duplicate the document.
     */
    public function organize(User $user, Document $document): bool
    {
        return $document->user_id === $user->id || $user->isAdmin();
    }

    /**
     * Determine whether the user can replace the document's content with a new version.
     * Like any other upload, this also needs edit access to the folder it's in.
     */
    public function addVersion(User $user, Document $document): bool
    {
        return $this->organize($user, $document)
            && (! $document->folder || $document->folder->userCanEdit($user));
    }

    /**
     * Determine whether the user can duplicate the document in place, which adds a
     * file to the folder it's in.
     */
    public function duplicate(User $user, Document $document): bool
    {
        return $this->organize($user, $document)
            && (! $document->folder || $document->folder->userCanEdit($user));
    }

    /**
     * Determine whether the user can create or revoke public share links for the document.
     */
    public function share(User $user, Document $document): bool
    {
        return $document->user_id === $user->id || $user->isAdmin();
    }
}
