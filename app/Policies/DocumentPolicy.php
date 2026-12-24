<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;

class DocumentPolicy
{
    /**
     * Determine whether the user can open the document. Downloading it is a separate
     * question: see download().
     */
    public function view(User $user, Document $document): bool
    {
        if ($document->user_id === $user->id || $user->isAdmin()) {
            return true;
        }

        if ($document->folder && ! $document->folder->userHasAccess($user)) {
            return false;
        }

        if ($document->isObsolete()) {
            // Kept on record for the people it belonged to. Nobody else should be using it.
            return (bool) $document->folder?->userCanDownload($user);
        }

        return $document->isApproved() || $this->canApproveIn($user, $document);
    }

    /**
     * Determine whether the user can take a copy of the document, not just preview it:
     * people in the team its folder belongs to, whoever approves there, and its owner.
     */
    public function download(User $user, Document $document): bool
    {
        return $this->view($user, $document)
            && ($document->user_id === $user->id || $user->isAdmin() || (bool) $document->folder?->userCanDownload($user));
    }

    /**
     * Admins, and the owner while they're in the team the document belongs to. One that's
     * in no team stays its owner's, so they can still move it into their team.
     */
    protected function owns(User $user, Document $document): bool
    {
        return $user->isAdmin()
            || ($document->user_id === $user->id && (! $document->folder?->teamFolder() || $document->folder->isInTeamOf($user)));
    }

    /**
     * Whether the user can add files where this document is.
     */
    protected function canEditIn(User $user, Document $document): bool
    {
        return $document->folder ? $document->folder->userCanEdit($user) : $user->isAdmin();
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
     * Determine whether the user can open a version from the document's history.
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
            : $user->canApproveOutsideFolders();
    }

    /**
     * Determine whether the user can delete the document. An obsolete one is a record, so
     * only admins can.
     */
    public function delete(User $user, Document $document): bool
    {
        return $document->isObsolete() ? $user->isAdmin() : $this->owns($user, $document);
    }

    /**
     * Determine whether the user can change the document's code and title.
     */
    public function editDetails(User $user, Document $document): bool
    {
        return $this->owns($user, $document) || $this->canApproveIn($user, $document);
    }

    /**
     * Determine whether the user can confirm that the document is still right as it is,
     * which starts its next review period.
     */
    public function completeReview(User $user, Document $document): bool
    {
        return $document->isApproved() && ! $document->isObsolete() && $this->canApproveIn($user, $document);
    }

    /**
     * Determine whether the user can take the document out of use.
     */
    public function makeObsolete(User $user, Document $document): bool
    {
        return $document->isApproved() && ! $document->isObsolete() && $this->canApproveIn($user, $document);
    }

    public function reinstate(User $user, Document $document): bool
    {
        return $document->isObsolete() && $this->canApproveIn($user, $document);
    }

    /**
     * Determine whether the user can approve or reject the document, or the new version
     * waiting on it. Nobody reviews their own document or a version they uploaded.
     */
    public function review(User $user, Document $document): bool
    {
        if ($document->isObsolete() || $document->user_id === $user->id || $document->submitter()->id === $user->id) {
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
     * Determine whether the user can comment on the document. Other teams only preview it.
     */
    public function comment(User $user, Document $document): bool
    {
        return $this->download($user, $document);
    }

    /**
     * Determine whether the user can add or remove tags on the document.
     */
    public function tag(User $user, Document $document): bool
    {
        return $this->download($user, $document);
    }

    /**
     * Determine whether the user can move, copy, or duplicate the document.
     */
    public function organize(User $user, Document $document): bool
    {
        return $this->owns($user, $document);
    }

    /**
     * Determine whether the user can replace the document's content with a new version.
     * Like any other upload, this also needs edit access to the folder it's in.
     */
    public function addVersion(User $user, Document $document): bool
    {
        return ! $document->isObsolete()
            && $this->organize($user, $document)
            && $this->canEditIn($user, $document);
    }

    /**
     * Determine whether the user can duplicate the document in place, which adds a
     * file to the folder it's in.
     */
    public function duplicate(User $user, Document $document): bool
    {
        return ! $document->isObsolete()
            && $this->organize($user, $document)
            && $this->canEditIn($user, $document);
    }

    /**
     * Determine whether the user can ask people to confirm they've read the document, and
     * see who has. There's nothing for them to read until it's approved.
     */
    public function requestReading(User $user, Document $document): bool
    {
        return $document->isApproved() && ! $document->isObsolete() && $this->organize($user, $document);
    }

    /**
     * Determine whether the user can create or revoke public share links for the document:
     * admins, and approvers in their own teams.
     */
    public function share(User $user, Document $document): bool
    {
        if ($document->isObsolete()) {
            return false;
        }

        return $user->isAdmin()
            || ($user->isApprover() && (bool) $document->folder?->isInTeamOf($user) && $this->view($user, $document));
    }
}
