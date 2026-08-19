<?php

namespace App\Livewire\Drive;

use App\Models\Document;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Approvals extends Component
{
    public ?int $reviewingId = null;

    public string $rejectionReason = '';

    public function mount(): void
    {
        abort_unless(Auth::user()->canApprove(), 403);
    }

    #[Computed]
    public function pending()
    {
        $user = Auth::user();

        return Document::query()
            ->where('status', Document::STATUS_PENDING)
            ->with(['user', 'folder'])
            ->oldest()
            ->get()
            ->filter(fn (Document $document) => $document->folder
                ? $document->folder->userCanApprove($user)
                : $user->canApprove())
            ->values();
    }

    public function approve(int $id): void
    {
        $document = Document::findOrFail($id);

        Gate::authorize('review', $document);

        $document->update([
            'status' => Document::STATUS_APPROVED,
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        unset($this->pending);
    }

    public function startReject(int $id): void
    {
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

        $document->update([
            'status' => Document::STATUS_REJECTED,
            'approved_by' => Auth::id(),
            'approved_at' => now(),
            'rejection_reason' => $this->rejectionReason,
        ]);

        $this->reviewingId = null;
        $this->rejectionReason = '';
        unset($this->pending);
    }

    public function render()
    {
        return view('livewire.drive.approvals');
    }
}
