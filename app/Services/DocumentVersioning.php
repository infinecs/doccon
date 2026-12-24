<?php

namespace App\Services;

use App\Models\ApprovalDelegation;
use App\Models\Document;
use App\Models\DocumentReview;
use App\Models\DocumentVersion;
use App\Models\FolderPermission;
use App\Models\User;
use App\Notifications\DocumentPendingApproval;
use App\Notifications\DocumentReviewed;
use App\Notifications\ReadConfirmationRequested;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
     *
     * @param  string  $changeType  DocumentVersion::CHANGE_MINOR or CHANGE_MAJOR, which decides its label.
     * @param  string|null  $changeNotes  What the uploader says has changed.
     */
    public function submit(Document $document, string $path, ?string $mimeType, int $size, User $uploader, string $changeType = DocumentVersion::CHANGE_MAJOR, ?string $changeNotes = null): void
    {
        $becameCurrent = DB::transaction(function () use ($document, $path, $mimeType, $size, $uploader, $changeType, $changeNotes) {
            $locked = Document::lockForUpdate()->findOrFail($document->id);
            $autoApproved = $uploader->isSuperAdmin();

            $version = new DocumentVersion([
                'version_number' => $locked->nextVersionNumber(),
                'version_label' => $locked->nextVersionLabel($changeType),
                'change_type' => $changeType,
                'change_notes' => $changeNotes,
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

                return false;
            }

            $this->makeCurrent($locked, $version, [
                'status' => $autoApproved ? Document::STATUS_APPROVED : Document::STATUS_PENDING,
                'approved_by' => null,
                'approved_at' => $autoApproved ? now() : null,
            ]);

            return true;
        });

        $document->refresh();

        if ($document->versionAwaitingReview() !== null) {
            $this->notifyApprovers($document);
        }

        if ($becameCurrent) {
            $this->publishCurrentVersion($document);
        }
    }

    /**
     * Approve whatever is waiting on this document: the document itself, or its new version.
     * Returns false, changing nothing, if that isn't $expectedVersion any more.
     */
    public function approve(Document $document, User $reviewer, ?int $expectedVersion = null): bool
    {
        $becameCurrent = false;

        $approved = $this->review($document, $reviewer, $expectedVersion, function (Document $document, ?DocumentVersion $version) use ($reviewer, &$becameCurrent) {
            $approval = ['status' => Document::STATUS_APPROVED, 'approved_by' => $reviewer->id, 'approved_at' => now()];

            if ($version) {
                $this->makeCurrent($document, $version, $approval);
                $version->delete();
                $becameCurrent = true;
            } else {
                $document->update([...$approval, 'rejection_reason' => null]);
            }
        }, DocumentReview::DECISION_APPROVED);

        if ($becameCurrent) {
            $this->publishCurrentVersion($document);
        }

        return $approved;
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
     * Make a version that has just become current searchable, and ask for it to be read
     * again if people have to confirm this document.
     */
    protected function publishCurrentVersion(Document $document): void
    {
        app(ContentIndexer::class)->indexNewFile($document);
        $document->refresh();

        if ($document->isApproved()) {
            app(ReadConfirmations::class)->notifyWaiting($document, ReadConfirmationRequested::REASON_NEW_VERSION);
        }
    }

    public function notifyApprovers(Document $document): void
    {
        // The file is already saved, so an email that fails is logged instead of failing the upload.
        $this->approversFor($document)->each(fn (User $user) => rescue(fn () => $user->notify(new DocumentPendingApproval($document))));

        // Reminders are timed from here.
        Document::whereKey($document->id)->toBase()->update(['approvers_notified_at' => now()]);
    }

    /**
     * Who to tell that this document is waiting: the folder's configured approvers if it
     * has any, otherwise its team's approvers, plus anyone they've delegated to. If none
     * of them can act on it, for example because the only approver uploaded it, admins.
     *
     * @param  string  $ability  What they have to be able to do, from DocumentPolicy.
     * @return Collection<int, User>
     */
    public function approversFor(Document $document, string $ability = 'review'): Collection
    {
        $source = $document->folder?->accessSource();

        if ($source && $source->approvers()->exists()) {
            $approvers = $source->approvers()->with(['user', 'team.members'])->get()
                ->flatMap(fn (FolderPermission $permission) => $permission->isTeamGrant() ? $permission->team->members : [$permission->user])
                ->unique('id');
        } else {
            $approvers = $document->folder?->teamFolder()?->team->members()->where('role', User::ROLE_APPROVER)->get() ?? collect();
        }

        $able = $this->withDelegatesWhoCan($ability, $document, $approvers);

        return $able->isNotEmpty()
            ? $able
            : $this->withDelegatesWhoCan($ability, $document, User::whereIn('role', [User::ROLE_ADMIN, User::ROLE_SUPERADMIN])->get());
    }

    /**
     * @param  Collection<int, User>  $approvers
     * @return Collection<int, User>
     */
    protected function withDelegatesWhoCan(string $ability, Document $document, Collection $approvers): Collection
    {
        $delegates = ApprovalDelegation::active()->whereIn('delegator_id', $approvers->pluck('id'))->with('delegate')->get()->pluck('delegate');

        return $approvers->toBase()->merge($delegates)
            ->filter(fn (?User $user) => $user && ! $user->isSuspended() && $user->can($ability, $document))
            ->unique('id')
            ->values();
    }

    protected function review(Document $document, User $reviewer, ?int $expectedVersion, callable $decide, string $decision, ?string $reason = null): bool
    {
        $review = DB::transaction(function () use ($document, $reviewer, $expectedVersion, $decide, $decision, $reason) {
            $locked = Document::lockForUpdate()->findOrFail($document->id);
            $number = $locked->versionAwaitingReview();
            $label = $locked->versionLabelAwaitingReview();

            if ($number === null || ($expectedVersion !== null && $expectedVersion !== $number)) {
                return null;
            }

            $submitter = $locked->submitter();
            $decide($locked, $locked->pendingVersion);

            return DocumentReview::create([
                'document_id' => $locked->id,
                'document_name' => $locked->original_name,
                'version_number' => $number,
                'version_label' => $label,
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
            ->each(fn (User $user) => rescue(fn () => $user->notify(new DocumentReviewed($document, $review))));

        return true;
    }

    /**
     * Documents keep their name, except that one from before every file had to be a PDF
     * changes from "Policy.docx" to "Policy.pdf" with its first PDF version.
     */
    protected function nameFor(Document $document, DocumentVersion $version): string
    {
        if (! $version->isPdf() || Str::lower(pathinfo($document->original_name, PATHINFO_EXTENSION)) === 'pdf') {
            return $document->original_name;
        }

        $base = pathinfo($document->original_name, PATHINFO_FILENAME);
        $name = "{$base}.pdf";

        for ($number = 2; Document::where('folder_id', $document->folder_id)->where('original_name', $name)->exists(); $number++) {
            $name = "{$base} ({$number}).pdf";
        }

        return $name;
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
            'version_label' => $document->version_label,
            'change_type' => $document->change_type,
            'change_notes' => $document->change_notes,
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
            'original_name' => $this->nameFor($document, $version),
            'path' => $version->path,
            'mime_type' => $version->mime_type,
            'size' => $version->size,
            'content_hash' => $disk->exists($version->path) ? hash_file('sha256', $disk->path($version->path)) : null,
            'current_version' => $version->version_number,
            'version_label' => $version->version_label,
            'change_type' => $version->change_type,
            'change_notes' => $version->change_notes,
            'version_uploaded_by' => $version->uploaded_by,
            'version_uploaded_at' => $version->uploaded_at,
            'content' => null,
            'content_indexed_at' => null,
            'rejection_reason' => null,
            ...$approval,
        ]);

        $document->save();
    }
}
