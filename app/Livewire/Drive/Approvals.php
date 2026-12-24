<?php

namespace App\Livewire\Drive;

use App\Models\ApprovalDelegation;
use App\Models\Document;
use App\Models\DocumentAccess;
use App\Models\DocumentReview;
use App\Models\Folder;
use App\Models\User;
use App\Services\DocumentVersioning;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class Approvals extends Component
{
    public const AGING_HOURS = 48;

    public ?int $reviewingId = null;

    public ?int $previewingId = null;

    public string $rejectionReason = '';

    /** @var array<int, int> */
    public array $selected = [];

    /**
     * The version of each pending document that was first on screen, by document ID, so
     * that a decision never applies to a version uploaded after the reviewer looked.
     *
     * @var array<int, int>
     */
    #[Locked]
    public array $shownVersions = [];

    public bool $showBulkRejectModal = false;

    public string $bulkRejectionReason = '';

    public string $tab = 'pending';

    public string $filterFolderId = '';

    public string $filterUploaderId = '';

    public string $filterDecision = '';

    public string $sortDirection = 'asc';

    public bool $showDelegateModal = false;

    public string $delegateUserId = '';

    public string $delegateExpiresAt = '';

    public function mount(): void
    {
        abort_unless(Auth::user()->canApprove(), 403);
    }

    #[Computed]
    public function myDelegation(): ?ApprovalDelegation
    {
        return Auth::user()->activeDelegation();
    }

    #[Computed]
    public function delegateCandidates()
    {
        return User::query()
            ->where('id', '!=', Auth::id())
            ->orderBy('name')
            ->get();
    }

    public function openDelegateModal(): void
    {
        $this->showDelegateModal = true;
        $this->delegateUserId = '';
        $this->delegateExpiresAt = '';
    }

    public function closeDelegateModal(): void
    {
        $this->showDelegateModal = false;
    }

    public function setDelegate(): void
    {
        $data = $this->validate([
            'delegateUserId' => ['required', 'integer', 'exists:users,id'],
            'delegateExpiresAt' => ['nullable', 'date', 'after:now'],
        ]);

        if ((int) $data['delegateUserId'] === Auth::id()) {
            $this->addError('delegateUserId', "You can't delegate to yourself.");

            return;
        }

        ApprovalDelegation::updateOrCreate(
            ['delegator_id' => Auth::id()],
            ['delegate_id' => $data['delegateUserId'], 'expires_at' => $data['delegateExpiresAt'] ?: null]
        );

        $this->showDelegateModal = false;
        unset($this->myDelegation, $this->pendingBase, $this->pending);
    }

    public function revokeDelegate(): void
    {
        ApprovalDelegation::where('delegator_id', Auth::id())->delete();

        unset($this->myDelegation, $this->pendingBase, $this->pending);
    }

    public function switchTab(string $tab): void
    {
        $this->tab = in_array($tab, ['pending', 'history'], true) ? $tab : 'pending';
        $this->filterFolderId = '';
        $this->filterUploaderId = '';
        $this->filterDecision = '';
    }

    /**
     * All documents with something for this user to review (the document itself or a new
     * version of it), before the folder/uploader filters are applied — the base set the
     * filter dropdown options are drawn from.
     */
    #[Computed]
    public function pendingBase()
    {
        $user = Auth::user();

        return Document::query()
            ->awaitingReview()
            ->with(['user', 'folder', 'versionUploader', 'pendingVersion.uploadedBy'])
            ->get()
            ->sortBy(fn (Document $document) => $document->submittedAt(), SORT_REGULAR, $this->sortDirection === 'desc')
            ->filter(fn (Document $document) => $document->folder
                ? $document->folder->userCanApprove($user)
                : $user->canApproveOutsideFolders())
            ->values();
    }

    #[Computed]
    public function pending()
    {
        return $this->pendingBase
            ->when($this->filterFolderId !== '', fn ($items) => $items->filter(
                fn (Document $document) => (string) $document->folder_id === $this->filterFolderId
            ))
            ->when($this->filterUploaderId !== '', fn ($items) => $items->filter(
                fn (Document $document) => (string) $document->submitter()->id === $this->filterUploaderId
            ))
            ->values();
    }

    /**
     * Pending documents this user can actually act on (excludes their own uploads,
     * which are always visible in the queue but can't be self-approved).
     */
    #[Computed]
    public function selectablePendingIds(): array
    {
        $user = Auth::user();

        return $this->pending->filter(fn (Document $document) => $user->can('review', $document))->pluck('id')->values()->all();
    }

    /**
     * Distinct folders/uploaders across the whole eligible queue (unaffected by the
     * current filter selection), for the filter dropdowns.
     */
    #[Computed]
    public function pendingFilterFolders()
    {
        return $this->pendingBase->pluck('folder')->filter()->unique('id')->sortBy('name')->values();
    }

    #[Computed]
    public function pendingFilterUploaders()
    {
        return $this->pendingBase->map(fn (Document $document) => $document->submitter())->unique('id')->sortBy('name')->values();
    }

    /**
     * The document being previewed. Null once it's been reviewed or has a newer version
     * than the one on screen, so a preview never shows something else than what's decided on.
     */
    #[Computed]
    public function previewDocument(): ?Document
    {
        $document = $this->previewingId ? Document::with('pendingVersion')->find($this->previewingId) : null;

        return $document
            && Gate::allows('viewUnapproved', $document)
            && $document->versionAwaitingReview() !== null
            && $document->versionAwaitingReview() === ($this->shownVersions[$document->id] ?? null)
                ? $document
                : null;
    }

    public function openPreview(int $id): void
    {
        $document = Document::findOrFail($id);

        Gate::authorize('viewUnapproved', $document);

        $this->previewingId = $id;
        unset($this->previewDocument);

        if (! $this->previewDocument) {
            $this->previewingId = null;
            $this->addError('review', "\"{$document->original_name}\" was reviewed or replaced by a newer version after you opened this page. The list is now up to date.");
            unset($this->shownVersions[$id], $this->pendingBase, $this->pending);

            return;
        }

        DocumentAccess::create([
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'user_id' => Auth::id(),
            'action' => DocumentAccess::ACTION_VIEWED,
        ]);
    }

    public function closePreview(): void
    {
        $this->previewingId = null;
        unset($this->previewDocument);
    }

    public function toggleSelected(int $id): void
    {
        if (($index = array_search($id, $this->selected, true)) !== false) {
            array_splice($this->selected, $index, 1);
        } else {
            $this->selected[] = $id;
        }
    }

    public function toggleSelectAll(): void
    {
        $allIds = $this->selectablePendingIds;

        $this->selected = count($this->selected) >= count($allIds) ? [] : $allIds;
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function approve(int $id): void
    {
        $document = Document::findOrFail($id);

        Gate::authorize('review', $document);

        if (! $this->versioning()->approve($document, Auth::user(), $this->shownVersions[$id] ?? null)) {
            $this->reportOutdated([$document]);
        }

        $this->closePreview();
        unset($this->shownVersions[$id], $this->pendingBase, $this->pending);
    }

    public function bulkApprove(): void
    {
        $this->reviewSelected(fn (Document $document, ?int $version) => $this->versioning()->approve($document, Auth::user(), $version));
    }

    protected function versioning(): DocumentVersioning
    {
        return app(DocumentVersioning::class);
    }

    /**
     * Apply a decision to every selected document this user may review.
     *
     * @param  callable(Document, ?int): bool  $decide
     */
    protected function reviewSelected(callable $decide): void
    {
        $outdated = [];

        foreach ($this->selected as $id) {
            $document = Document::find($id);

            if ($document && Gate::allows('review', $document) && ! $decide($document, $this->shownVersions[$id] ?? null)) {
                $outdated[] = $document;
            }
        }

        $this->reportOutdated($outdated);

        $this->shownVersions = array_diff_key($this->shownVersions, array_flip($this->selected));
        $this->selected = [];
        unset($this->pendingBase, $this->pending);
    }

    /**
     * @param  array<int, Document>  $documents
     */
    protected function reportOutdated(array $documents): void
    {
        if ($documents !== []) {
            $names = collect($documents)->map(fn (Document $document) => "\"{$document->original_name}\"")->join(', ', ' and ');

            $this->addError('review', "Not reviewed: {$names}. Someone reviewed it or uploaded a newer version after you opened this page. The list is now up to date.");
        }
    }

    public function startReject(int $id): void
    {
        $this->closePreview();
        $this->reviewingId = $id;
        $this->rejectionReason = '';
    }

    public function cancelReject(): void
    {
        $this->reviewingId = null;
        $this->rejectionReason = '';
    }

    public function reject(): void
    {
        $document = Document::findOrFail($this->reviewingId);

        Gate::authorize('review', $document);

        $this->validate([
            'rejectionReason' => ['required', 'string', 'max:1000'],
        ]);

        if (! $this->versioning()->reject($document, Auth::user(), $this->rejectionReason, $this->shownVersions[$document->id] ?? null)) {
            $this->reportOutdated([$document]);
        }

        $this->reviewingId = null;
        $this->rejectionReason = '';
        unset($this->shownVersions[$document->id], $this->pendingBase, $this->pending);
    }

    public function startBulkReject(): void
    {
        $this->showBulkRejectModal = true;
        $this->bulkRejectionReason = '';
    }

    public function cancelBulkReject(): void
    {
        $this->showBulkRejectModal = false;
        $this->bulkRejectionReason = '';
    }

    public function bulkReject(): void
    {
        $this->validate([
            'bulkRejectionReason' => ['required', 'string', 'max:1000'],
        ]);

        $reason = $this->bulkRejectionReason;
        $this->reviewSelected(fn (Document $document, ?int $version) => $this->versioning()->reject($document, Auth::user(), $reason, $version));

        $this->showBulkRejectModal = false;
        $this->bulkRejectionReason = '';
    }

    /**
     * The most recent review decisions this user is eligible to see, before the
     * folder/uploader/decision filters are applied.
     */
    #[Computed]
    public function historyBase()
    {
        $user = Auth::user();

        return DocumentReview::query()
            ->with(['folder', 'uploader', 'reviewer'])
            ->latest()
            ->limit(200)
            ->get()
            ->filter(function (DocumentReview $review) use ($user) {
                $folder = $review->folder_id ? Folder::find($review->folder_id) : null;

                return $folder ? $folder->userCanApprove($user) : $user->canApproveOutsideFolders();
            })
            ->values();
    }

    #[Computed]
    public function history()
    {
        return $this->historyBase
            ->when($this->filterFolderId !== '', fn ($items) => $items->filter(
                fn (DocumentReview $review) => (string) $review->folder_id === $this->filterFolderId
            ))
            ->when($this->filterUploaderId !== '', fn ($items) => $items->filter(
                fn (DocumentReview $review) => (string) $review->uploaded_by === $this->filterUploaderId
            ))
            ->when($this->filterDecision !== '', fn ($items) => $items->filter(
                fn (DocumentReview $review) => $review->decision === $this->filterDecision
            ))
            ->values();
    }

    #[Computed]
    public function historyFilterFolders()
    {
        return $this->historyBase->pluck('folder')->filter()->unique('id')->sortBy('name')->values();
    }

    #[Computed]
    public function historyFilterUploaders()
    {
        return $this->historyBase->pluck('uploader')->filter()->unique('id')->sortBy('name')->values();
    }

    public function exportHistoryCsv(): StreamedResponse
    {
        $history = $this->history;

        return response()->streamDownload(function () use ($history) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['File', 'Version', 'Decision', 'Location', 'Uploader', 'Reviewer', 'Reason', 'When']);

            foreach ($history as $review) {
                fputcsv($handle, [
                    $review->document_name,
                    $review->version_label ?? '',
                    ucfirst($review->decision),
                    $review->folder->name ?? 'Drive root',
                    $review->uploader->name ?? 'Deleted user',
                    $review->reviewer->name ?? 'Deleted user',
                    $review->reason ?? '',
                    $review->created_at->toDateTimeString(),
                ]);
            }

            fclose($handle);
        }, 'approval-history-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function render()
    {
        $this->shownVersions += $this->pending->mapWithKeys(fn (Document $document) => [$document->id => $document->versionAwaitingReview()])->all();

        return view('livewire.drive.approvals');
    }
}
