<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentReview;
use App\Models\DocumentVersion;
use App\Models\FolderPermission;
use App\Models\User;
use App\Notifications\DocumentPendingApproval;
use App\Notifications\DocumentReviewed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Moves document content through approval. A document's own row always holds the version
 * people should be using, so a new version of an approved document waits in
 * document_versions and only replaces that content once somebody approves it.
 */
class DocumentVersioning
{
    /**
     * Add a file that's already in storage as the document's next version. It takes over
     * straight away if a super admin added it, or if the document has no approved content
     * to protect; otherwise it waits for approval.
     */
    public function submit(Document $document, string $path, ?string $mimeType, int $size, User $uploader): void
    {
        DB::transaction(function () use ($document, $path, $mimeType, $size, $uploader) {
            $locked = Document::lockForUpdate()->findOrFail($document->id);
            $autoApproved = $uploader->isSuperAdmin();

            $version = new DocumentVersion([
                'version_number' => $locked->nextVersionNumber(),
                'path' => $path,
                'mime_type' => $mimeType,
                'size' => $size,
                'status' => DocumentVersion::STATUS_PENDING,
                'uploaded_by' => $uploader->id,
                'uploaded_at' => now(),
            ]);

            $locked->pendingVersion()->update(['status' => DocumentVersion::STATUS_WITHDRAWN]);

            if ($locked->isApproved() && ! $autoApproved) {
                $locked->versions()->save($version);

                return;
            }

            $this->makeCurrent($locked, $version, [
                'status' => $autoApproved ? Document::STATUS_APPROVED : Document::STATUS_PENDING,
                'approved_by' => null,
                'approved_at' => $autoApproved ? now() : null,
            ]);
        });

        $document->refresh();

        if ($document->versionAwaitingReview() !== null) {
            $this->notifyApprovers($document);
        }
    }

    /**
     * Approve whatever is waiting on this document: the document itself, or its new version.
     * Returns false, changing nothing, if that isn't $expectedVersion any more.
     */
    public function approve(Document $document, User $reviewer, ?int $expectedVersion = null): bool
    {
        return $this->review($document, $reviewer, $expectedVersion, function (Document $document, ?DocumentVersion $version) use ($reviewer) {
            $approval = ['status' => Document::STATUS_APPROVED, 'approved_by' => $reviewer->id, 'approved_at' => now()];

            if ($version) {
                $this->makeCurrent($document, $version, $approval);
                $version->delete();
            } else {
                $document->update([...$approval, 'rejection_reason' => null]);
            }
        }, DocumentReview::DECISION_APPROVED);
    }

    /**
     * Reject whatever is waiting on this document. Rejecting a new version leaves the
     * approved one in place. Returns false under the same conditions as approve().
     */
    public function reject(Document $document, User $reviewer, string $reason, ?int $expectedVersion = null): bool
    {
        return $this->review($document, $reviewer, $expectedVersion, function (Document $document, ?DocumentVersion $version) use ($reviewer, $reason) {
            if ($version) {
                $version->update(['status' => DocumentVersion::STATUS_REJECTED, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'rejection_reason' => $reason]);
            } else {
                $document->update(['status' => Document::STATUS_REJECTED, 'approved_by' => $reviewer->id, 'approved_at' => now(), 'rejection_reason' => $reason]);
            }
        }, DocumentReview::DECISION_REJECTED, $reason);
    }

    /**
     * Notify whoever is eligible to review this document: the folder's configured
     * approvers if it has any, otherwise every manager-and-above in the system.
     */
    public function notifyApprovers(Document $document): void
    {
        $source = $document->folder?->accessSource();

        if ($source && $source->approvers()->exists()) {
            $approvers = $source->approvers()->with(['user', 'team.members'])->get()
                ->flatMap(fn (FolderPermission $permission) => $permission->isTeamGrant() ? $permission->team->members : [$permission->user])
                ->unique('id');
        } else {
            $approvers = User::whereIn('role', [User::ROLE_MANAGER, User::ROLE_ADMIN, User::ROLE_SUPERADMIN])->get();
        }

        $approvers->whereNotIn('id', [$document->user_id, $document->submitter()->id])
            ->each(fn (User $user) => $user->notify(new DocumentPendingApproval($document)));
    }

    protected function review(Document $document, User $reviewer, ?int $expectedVersion, callable $decide, string $decision, ?string $reason = null): bool
    {
        $review = DB::transaction(function () use ($document, $reviewer, $expectedVersion, $decide, $decision, $reason) {
            $locked = Document::lockForUpdate()->findOrFail($document->id);
            $number = $locked->versionAwaitingReview();

            if ($number === null || ($expectedVersion !== null && $expectedVersion !== $number)) {
                return null;
            }

            $submitter = $locked->submitter();
            $decide($locked, $locked->pendingVersion);

            return DocumentReview::create([
                'document_id' => $locked->id,
                'document_name' => $locked->original_name,
                'version_number' => $number,
                'folder_id' => $locked->folder_id,
                'uploaded_by' => $submitter->id,
                'decision' => $decision,
                'reason' => $reason,
                'reviewer_id' => $reviewer->id,
            ]);
        });

        if (! $review) {
            return false;
        }

        $document->refresh();

        collect([$document->user, $review->uploader])->filter()->unique('id')
            ->each(fn (User $user) => $user->notify(new DocumentReviewed($document, $review)));

        return true;
    }

    /**
     * Put a version's content on the document, keeping what was there in the history.
     *
     * @param  array<string, mixed>  $approval
     */
    protected function makeCurrent(Document $document, DocumentVersion $version, array $approval): void
    {
        $document->versions()->create([
            'version_number' => $document->current_version,
            'path' => $document->path,
            'mime_type' => $document->mime_type,
            'size' => $document->size,
            'status' => $document->isPending() ? DocumentVersion::STATUS_WITHDRAWN : $document->status,
            'reviewed_by' => $document->approved_by,
            'reviewed_at' => $document->approved_at,
            'rejection_reason' => $document->rejection_reason,
            'uploaded_by' => $document->version_uploaded_by ?? $document->user_id,
            'uploaded_at' => $document->version_uploaded_at ?? $document->created_at,
        ]);

        $disk = Storage::disk('local');

        $document->fill([
            'path' => $version->path,
            'mime_type' => $version->mime_type,
            'size' => $version->size,
            'content_hash' => $disk->exists($version->path) ? hash_file('sha256', $disk->path($version->path)) : null,
            'current_version' => $version->version_number,
            'version_uploaded_by' => $version->uploaded_by,
            'version_uploaded_at' => $version->uploaded_at,
            'rejection_reason' => null,
            ...$approval,
        ]);

        $document->content = $document->extractSearchableContent();
        $document->save();
    }
}
