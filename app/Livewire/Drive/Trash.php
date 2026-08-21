<?php

namespace App\Livewire\Drive;

use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\Folder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Trash extends Component
{
    #[Computed]
    public function trashedFolders()
    {
        $user = Auth::user();

        return Folder::onlyTrashed()
            ->when(! $user->isAdmin(), fn ($query) => $query->where('deleted_by', $user->id))
            ->with(['parent', 'deletedBy'])
            ->orderByDesc('deleted_at')
            ->get();
    }

    #[Computed]
    public function trashedDocuments()
    {
        $user = Auth::user();

        return Document::onlyTrashed()
            ->when(! $user->isAdmin(), fn ($query) => $query->where('deleted_by', $user->id))
            ->with(['folder', 'deletedBy'])
            ->orderByDesc('deleted_at')
            ->get();
    }

    #[Computed]
    public function isEmpty(): bool
    {
        return $this->trashedFolders->isEmpty() && $this->trashedDocuments->isEmpty();
    }

    public function restoreFolder(int $id): void
    {
        $folder = Folder::onlyTrashed()->findOrFail($id);

        $this->authorizeTrashAccess($folder->deleted_by);

        if ($folder->parent_id !== null && ! Folder::whereKey($folder->parent_id)->exists()) {
            $folder->parent_id = null;
        }

        $folder->deleted_by = null;
        $folder->save();
        $folder->restore();

        unset($this->trashedFolders);
    }

    public function restoreDocument(int $id): void
    {
        $document = Document::onlyTrashed()->findOrFail($id);

        $this->authorizeTrashAccess($document->deleted_by);

        if ($document->folder_id !== null && ! Folder::whereKey($document->folder_id)->exists()) {
            $document->folder_id = null;
        }

        $document->deleted_by = null;
        $document->save();
        $document->restore();

        DocumentActivity::create([
            'folder_id' => $document->folder_id,
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'action' => DocumentActivity::ACTION_RESTORED,
            'user_id' => Auth::id(),
        ]);

        unset($this->trashedDocuments);
    }

    public function permanentlyDeleteFolder(int $id): void
    {
        $folder = Folder::onlyTrashed()->findOrFail($id);

        $this->authorizeTrashAccess($folder->deleted_by);

        $this->purgeFolderDocuments($folder->id);
        $folder->forceDelete();

        unset($this->trashedFolders);
    }

    public function permanentlyDeleteDocument(int $id): void
    {
        $document = Document::onlyTrashed()->findOrFail($id);

        $this->authorizeTrashAccess($document->deleted_by);

        $document->purgeStorage();
        $document->forceDelete();

        unset($this->trashedDocuments);
    }

    public function emptyTrash(): void
    {
        foreach ($this->trashedDocuments as $document) {
            $document->purgeStorage();
            $document->forceDelete();
        }

        foreach ($this->trashedFolders as $folder) {
            $this->purgeFolderDocuments($folder->id);
            $folder->forceDelete();
        }

        unset($this->trashedFolders, $this->trashedDocuments);
    }

    protected function authorizeTrashAccess(?int $deletedBy): void
    {
        abort_unless(Auth::user()->isAdmin() || $deletedBy === Auth::id(), 403);
    }

    /**
     * Force-deleting a folder cascades at the DB level and would silently strand any
     * document rows still pointing at it (bypassing our storage cleanup), so purge them first.
     */
    protected function purgeFolderDocuments(int $folderId): void
    {
        Document::withTrashed()->where('folder_id', $folderId)->get()->each(function (Document $document) {
            $document->purgeStorage();
            $document->forceDelete();
        });
    }

    public function render()
    {
        return view('livewire.drive.trash');
    }
}
