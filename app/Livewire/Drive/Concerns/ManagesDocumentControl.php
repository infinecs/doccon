<?php

namespace App\Livewire\Drive\Concerns;

use App\Models\Document;
use App\Models\DocumentActivity;
use App\Services\DocumentRegister;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;

/**
 * A document's code and title, its periodic review, and taking it out of use. The windows
 * for these are in livewire/drive/partials/document-control.blade.php.
 */
trait ManagesDocumentControl
{
    public ?int $detailsDocumentId = null;

    public string $detailsCode = '';

    public string $detailsTitle = '';

    public ?int $completingReviewId = null;

    public ?int $retiringId = null;

    public string $obsoleteReason = '';

    public string $replacedById = '';

    /**
     * Called after any of these changes, so the page can refresh its list.
     */
    abstract protected function documentControlChanged(): void;

    #[Computed]
    public function detailsDocument(): ?Document
    {
        return $this->detailsDocumentId ? Document::withoutContent()->find($this->detailsDocumentId) : null;
    }

    #[Computed]
    public function completingReview(): ?Document
    {
        return $this->completingReviewId ? Document::withoutContent()->find($this->completingReviewId) : null;
    }

    #[Computed]
    public function retiring(): ?Document
    {
        return $this->retiringId ? Document::withoutContent()->find($this->retiringId) : null;
    }

    /**
     * Documents that can be named as the replacement for the one being retired.
     */
    #[Computed]
    public function replacementOptions(): Collection
    {
        $user = Auth::user();

        return $this->retiringId
            ? app(DocumentRegister::class)->inUse()
                ->filter(fn (Document $document) => $document->id !== $this->retiringId && $user->can('view', $document))
                ->sortBy(fn (Document $document) => mb_strtolower($document->code.' '.$document->displayTitle()), SORT_NATURAL)
                ->values()
            : collect();
    }

    public function openDocumentDetails(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('editDetails', $document);

        $this->resetErrorBag(['detailsCode', 'detailsTitle']);
        $this->detailsDocumentId = $id;
        $this->detailsCode = (string) $document->code;
        $this->detailsTitle = (string) $document->title;
        unset($this->detailsDocument);
    }

    public function closeDocumentDetails(): void
    {
        $this->reset('detailsDocumentId', 'detailsCode', 'detailsTitle');
    }

    public function saveDocumentDetails(): void
    {
        $document = Document::findOrFail($this->detailsDocumentId);
        Gate::authorize('editDetails', $document);

        $this->detailsCode = trim($this->detailsCode);
        $this->detailsTitle = trim($this->detailsTitle);

        // Counts obsolete documents and Trash too: a code is never used for something else.
        $this->validate([
            'detailsCode' => ['nullable', 'string', 'max:50', Rule::unique('documents', 'code')->ignore($document->id)],
            'detailsTitle' => ['nullable', 'string', 'max:255'],
        ], ['detailsCode.unique' => 'Another document already has this code. It may be obsolete or in Trash.'], ['detailsCode' => 'code', 'detailsTitle' => 'title']);

        $before = [$document->code, $document->title];
        $document->update(['code' => $this->detailsCode ?: null, 'title' => $this->detailsTitle ?: null]);

        if ($before !== [$document->code, $document->title]) {
            $describe = fn (?string $code, ?string $title) => trim(($code ?? 'no code').', '.($title ?? 'no title'));

            DocumentActivity::record($document, DocumentActivity::ACTION_DETAILS_CHANGED, Auth::user(), 'from '.$describe(...$before).' to '.$describe($document->code, $document->title));
        }

        $this->closeDocumentDetails();
        $this->documentControlChanged();
    }

    public function openCompleteReview(int $id): void
    {
        Gate::authorize('completeReview', Document::findOrFail($id));

        $this->completingReviewId = $id;
        unset($this->completingReview);
    }

    public function closeCompleteReview(): void
    {
        $this->completingReviewId = null;
    }

    public function completeReview(): void
    {
        $document = Document::findOrFail($this->completingReviewId);
        Gate::authorize('completeReview', $document);

        $document->update(['last_reviewed_at' => now(), 'last_reviewed_by' => Auth::id()]);
        DocumentActivity::record($document, DocumentActivity::ACTION_REVIEWED, Auth::user(), "version {$document->version_label}");

        $this->closeCompleteReview();
        $this->documentControlChanged();
    }

    public function openMakeObsolete(int $id): void
    {
        Gate::authorize('makeObsolete', Document::findOrFail($id));

        $this->reset('obsoleteReason', 'replacedById');
        $this->resetErrorBag(['obsoleteReason', 'replacedById']);
        $this->retiringId = $id;
        unset($this->retiring, $this->replacementOptions);
    }

    public function closeMakeObsolete(): void
    {
        $this->reset('retiringId', 'obsoleteReason', 'replacedById');
    }

    public function makeObsolete(): void
    {
        Gate::authorize('makeObsolete', Document::findOrFail($this->retiringId));

        $this->obsoleteReason = trim($this->obsoleteReason);

        $this->validate([
            'obsoleteReason' => ['required', 'string', 'max:1000'],
            'replacedById' => ['nullable', Rule::in($this->replacementOptions->pluck('id'))],
        ], [
            'obsoleteReason.required' => 'Write why this document is no longer used.',
            'replacedById.in' => 'Choose a document from the list.',
        ], ['obsoleteReason' => 'reason']);

        $document = DB::transaction(function () {
            $document = Document::lockForUpdate()->findOrFail($this->retiringId);
            Gate::authorize('makeObsolete', $document);

            if ($document->pendingVersion) {
                return null;
            }

            $document->update([
                'obsolete_at' => now(),
                'obsolete_by' => Auth::id(),
                'obsolete_reason' => $this->obsoleteReason,
                'replaced_by_id' => $this->replacedById ?: null,
            ]);

            return $document;
        });

        if (! $document) {
            $this->addError('obsoleteReason', 'A new version of this document is waiting for approval. Approve or reject that first.');

            return;
        }

        $replacement = $document->replacedBy;
        DocumentActivity::record($document, DocumentActivity::ACTION_MADE_OBSOLETE, Auth::user(), $this->obsoleteReason.($replacement ? " Replaced by {$replacement->original_name}." : ''));

        $this->closeMakeObsolete();
        $this->documentControlChanged();
    }

    public function reinstateDocument(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('reinstate', $document);

        $document->update(['obsolete_at' => null, 'obsolete_by' => null, 'obsolete_reason' => null, 'replaced_by_id' => null]);
        DocumentActivity::record($document, DocumentActivity::ACTION_REINSTATED, Auth::user());

        $this->documentControlChanged();
    }
}
