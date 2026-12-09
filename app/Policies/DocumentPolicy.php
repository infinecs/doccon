<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\DocumentVersion;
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

        return $document->isApproved() || $this->canApproveIn($user, $document);
    }

    /**
     * Determine whether the user can see versions that were never approved: ones that are
     * pending, rejected, or replaced before anyone reviewed them.
     */
    public function viewUnapproved(User $user, Document $document): bool
    {
        return $this->view($user, $document)
            && ($document->user_id === $user->id || $this->canApproveIn($user, $document));
    }

    /**
     * Determine whether the user can download a version from the document's history.
     */
    public function viewVersion(User $user, Document $document, DocumentVersion $version): bool
    {
        return $version->isApproved()
            ? $this->view($user, $document)
            : $this->viewUnapproved($user, $document);
    }

    protected function canApproveIn(User $user, Document $document): bool
    {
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
     * Determine whether the user can approve or reject the document, or the new version
     * waiting on it. Nobody reviews their own document or a version they uploaded.
     */
    public function review(User $user, Document $document): bool
    {
        if ($document->user_id === $user->id || $document->submitter()->id === $user->id) {
            return false;
        }

        return $this->canApproveIn($user, $document);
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
     * Determine whether the user can ask people to confirm they've read the document, and
     * see who has. There's nothing for them to read until it's approved.
     */
    public function requestReading(User $user, Document $document): bool
    {
        return $document->isApproved() && $this->organize($user, $document);
    }

    /**
     * Determine whether the user can create or revoke public share links for the document.
     */
    public function share(User $user, Document $document): bool
    {
        return $document->user_id === $user->id || $user->isAdmin();
    }
}
