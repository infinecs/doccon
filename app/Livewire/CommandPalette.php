<?php

namespace App\Livewire;

use App\Models\Document;
use App\Models\Folder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

class CommandPalette extends Component
{
    public string $query = '';

    /**
     * @return array<int, array{label: string, route: string, icon: string}>
     */
    #[Computed]
    public function pages(): array
    {
        $user = Auth::user();

        $pages = [
            ['label' => 'Drive', 'route' => 'drive.index'],
            ['label' => 'Document list', 'route' => 'documents.index'],
            ['label' => 'Teams', 'route' => 'teams.index'],
            ['label' => 'Trash', 'route' => 'drive.trash'],
            ['label' => 'Profile', 'route' => 'profile'],
        ];

        if ($user->canApprove()) {
            $pages[] = ['label' => 'Approvals', 'route' => 'drive.approvals'];
        }

        if ($user->isAdmin()) {
            $pages[] = ['label' => 'Dashboard', 'route' => 'admin.dashboard'];
            $pages[] = ['label' => 'Users', 'route' => 'admin.users'];
            $pages[] = ['label' => 'Audit log', 'route' => 'admin.audit-log'];
        }

        return $pages;
    }

    #[Computed]
    public function matchingPages()
    {
        $term = trim($this->query);

        if ($term === '') {
            return collect();
        }

        return collect($this->pages)->filter(fn (array $page) => stripos($page['label'], $term) !== false)->values();
    }

    #[Computed]
    public function matchingFolders()
    {
        $term = trim($this->query);

        if ($term === '') {
            return collect();
        }

        $user = Auth::user();

        return Folder::query()
            ->where('name', 'like', '%'.$term.'%')
            ->latest()
            ->limit(30)
            ->get()
            ->filter(fn (Folder $folder) => $folder->userHasAccess($user))
            ->take(6)
            ->values();
    }

    #[Computed]
    public function matchingDocuments()
    {
        $term = trim($this->query);

        if ($term === '') {
            return collect();
        }

        $user = Auth::user();

        return Document::query()
            ->notObsolete()
            ->namedLike($term)
            ->with('folder')
            ->latest()
            ->limit(40)
            ->get()
            ->filter(function (Document $document) use ($user) {
                if ($document->folder && ! $document->folder->userHasAccess($user)) {
                    return false;
                }

                $canApprove = $document->folder ? $document->folder->userCanApprove($user) : $user->canApproveOutsideFolders();

                return $canApprove || $document->isApproved() || $document->user_id === $user->id;
            })
            ->take(6)
            ->values();
    }

    #[Computed]
    public function hasResults(): bool
    {
        return $this->matchingPages->isNotEmpty() || $this->matchingFolders->isNotEmpty() || $this->matchingDocuments->isNotEmpty();
    }

    public function close(): void
    {
        $this->query = '';
    }

    public function render()
    {
        return view('livewire.command-palette');
    }
}
