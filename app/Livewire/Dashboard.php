<?php

namespace App\Livewire;

use App\Models\Document;
use App\Models\DocumentAccess;
use App\Models\DocumentActivity;
use App\Models\DocumentVersion;
use App\Models\Folder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    #[Computed]
    public function stats(): array
    {
        $user = Auth::user();
        $isAdmin = $user->isAdmin();

        $documentIds = $isAdmin
            ? Document::pluck('id')
            : Document::where('user_id', $user->id)->pluck('id');

        $storageBytes = Document::whereIn('id', $documentIds)->sum('size')
            + DocumentVersion::whereIn('document_id', $documentIds)->sum('size');

        return [
            'storage_bytes' => $storageBytes,
            'document_count' => $documentIds->count(),
            'folder_count' => $isAdmin ? Folder::count() : Folder::where('user_id', $user->id)->count(),
            'my_pending' => Document::where('user_id', $user->id)->where('status', Document::STATUS_PENDING)->count(),
            'awaiting_review' => $this->awaitingReviewCount(),
            'trashed_count' => Folder::onlyTrashed()->when(! $isAdmin, fn ($q) => $q->where('deleted_by', $user->id))->count()
                + Document::onlyTrashed()->when(! $isAdmin, fn ($q) => $q->where('deleted_by', $user->id))->count(),
        ];
    }

    protected function awaitingReviewCount(): int
    {
        $user = Auth::user();

        if (! $user->canApprove()) {
            return 0;
        }

        return Document::query()
            ->where('status', Document::STATUS_PENDING)
            ->where('user_id', '!=', $user->id)
            ->with('folder')
            ->get()
            ->filter(fn (Document $document) => $document->folder
                ? $document->folder->userCanApprove($user)
                : $user->canApprove())
            ->count();
    }

    #[Computed]
    public function recentActivity()
    {
        $user = Auth::user();
        $isAdmin = $user->isAdmin();

        return DocumentActivity::query()
            ->with(['user', 'folder'])
            ->latest()
            ->limit(50)
            ->get()
            ->filter(fn (DocumentActivity $activity) => $isAdmin
                || ! $activity->folder
                || $activity->folder->userHasAccess($user))
            ->take(15)
            ->values();
    }

    #[Computed]
    public function recentlyViewed()
    {
        $user = Auth::user();

        return DocumentAccess::where('user_id', $user->id)
            ->whereNotNull('document_id')
            ->with(['document.folder'])
            ->latest()
            ->limit(50)
            ->get()
            ->unique('document_id')
            ->filter(fn (DocumentAccess $access) => $access->document && ! $access->document->trashed())
            ->take(8)
            ->values();
    }

    public function render()
    {
        return view('livewire.dashboard');
    }
}
