<?php

namespace App\Livewire\Drive;

use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Index extends Component
{
    use WithFileUploads;

    #[Url(as: 'folder')]
    public ?int $folderId = null;

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $uploads = [];

    public bool $showNewFolderModal = false;

    public string $newFolderName = '';

    public bool $showUploadModal = false;

    public ?int $managingFolderId = null;

    public string $newPermissionUserId = '';

    public string $newPermissionTeamId = '';

    public string $newPermissionAccess = 'member';

    public function mount(?int $folderId = null): void
    {
        if ($folderId !== null) {
            $this->folderId = $folderId;
        }

        if ($this->folderId) {
            $folder = Folder::find($this->folderId);

            if (! $folder || ! $folder->userHasAccess(Auth::user())) {
                $this->folderId = null;
            }
        }
    }

    #[Computed]
    public function currentFolder(): ?Folder
    {
        return $this->folderId ? Folder::find($this->folderId) : null;
    }

    #[Computed]
    public function breadcrumbs(): array
    {
        return $this->currentFolder ? [...$this->currentFolder->ancestors(), $this->currentFolder] : [];
    }

    #[Computed]
    public function folders()
    {
        $user = Auth::user();

        return Folder::query()
            ->where('parent_id', $this->folderId)
            ->orderBy('name')
            ->withCount('documents', 'children')
            ->get()
            ->filter(fn (Folder $folder) => $folder->userHasAccess($user))
            ->values();
    }

    #[Computed]
    public function documents()
    {
        $user = Auth::user();
        $canApprove = $this->currentFolder ? $this->currentFolder->userCanApprove($user) : $user->canApprove();

        return Document::query()
            ->where('folder_id', $this->folderId)
            ->when(! $canApprove, function ($query) use ($user) {
                $query->where(function ($query) use ($user) {
                    $query->where('status', Document::STATUS_APPROVED)
                        ->orWhere('user_id', $user->id);
                });
            })
            ->with(['user', 'approver'])
            ->latest()
            ->get();
    }

    #[Computed]
    public function managingFolder(): ?Folder
    {
        return $this->managingFolderId
            ? Folder::with(['permissions.user'])->find($this->managingFolderId)
            : null;
    }

    #[Computed]
    public function allUsers()
    {
        return User::query()->orderBy('name')->get();
    }

    #[Computed]
    public function allTeams()
    {
        return Team::query()->orderBy('name')->get();
    }

    public function openFolder(?int $id): void
    {
        if ($id !== null) {
            $folder = Folder::findOrFail($id);
            Gate::authorize('view', $folder);
        }

        $this->folderId = $id;
        unset($this->breadcrumbs, $this->currentFolder, $this->folders, $this->documents);
    }

    public function createFolder(): void
    {
        $data = $this->validate([
            'newFolderName' => ['required', 'string', 'max:255'],
        ]);

        if (Folder::where('parent_id', $this->folderId)->where('name', $data['newFolderName'])->exists()) {
            $this->addError('newFolderName', 'A folder with this name already exists here.');

            return;
        }

        Folder::create([
            'parent_id' => $this->folderId,
            'user_id' => Auth::id(),
            'name' => $data['newFolderName'],
        ]);

        $this->reset('newFolderName', 'showNewFolderModal');
        unset($this->folders);
    }

    public function deleteFolder(int $id): void
    {
        $folder = Folder::withCount('documents', 'children')->findOrFail($id);

        Gate::authorize('delete', $folder);

        if ($folder->documents_count > 0 || $folder->children_count > 0) {
            $this->addError('folder', 'Only empty folders can be deleted.');

            return;
        }

        $folder->delete();
        unset($this->folders);
    }

    public function upload(): void
    {
        $this->validate([
            'uploads.*' => ['required', 'file', 'max:51200'],
        ]);

        foreach ($this->uploads as $upload) {
            $path = $upload->store('documents', 'local');

            Document::create([
                'folder_id' => $this->folderId,
                'user_id' => Auth::id(),
                'original_name' => $upload->getClientOriginalName(),
                'path' => $path,
                'mime_type' => $upload->getMimeType(),
                'size' => $upload->getSize(),
                'status' => Document::STATUS_PENDING,
            ]);
        }

        $this->reset('uploads', 'showUploadModal');
        unset($this->documents);
    }

    public function deleteDocument(int $id): void
    {
        $document = Document::findOrFail($id);

        Gate::authorize('delete', $document);

        Storage::disk('local')->delete($document->path);
        $document->delete();

        unset($this->documents);
    }

    public function openFolderSettings(int $id): void
    {
        $folder = Folder::findOrFail($id);

        Gate::authorize('manage', $folder);

        $this->managingFolderId = $id;
        $this->newPermissionUserId = '';
        $this->newPermissionTeamId = '';
        $this->newPermissionAccess = 'member';
    }

    public function closeFolderSettings(): void
    {
        $this->managingFolderId = null;
    }

    public function addFolderUser(): void
    {
        $folder = Folder::findOrFail($this->managingFolderId);

        Gate::authorize('manage', $folder);

        $data = $this->validate([
            'newPermissionUserId' => ['required'],
            'newPermissionAccess' => ['required', 'in:approver,member'],
        ]);

        $user = User::findOrFail($data['newPermissionUserId']);

        if ($data['newPermissionAccess'] === FolderPermission::ACCESS_APPROVER && ! $user->isManager()) {
            $this->addError('newPermissionUserId', 'Only managers and above can be assigned as approvers.');

            return;
        }

        FolderPermission::updateOrCreate(
            ['folder_id' => $folder->id, 'user_id' => $user->id],
            ['access' => $data['newPermissionAccess']]
        );

        $this->newPermissionUserId = '';
        unset($this->managingFolder, $this->folders);
    }

    public function addFolderTeam(): void
    {
        $folder = Folder::findOrFail($this->managingFolderId);

        Gate::authorize('manage', $folder);

        $data = $this->validate([
            'newPermissionTeamId' => ['required'],
            'newPermissionAccess' => ['required', 'in:approver,member'],
        ]);

        $team = Team::with('members')->findOrFail($data['newPermissionTeamId']);

        foreach ($team->members as $member) {
            if ($data['newPermissionAccess'] === FolderPermission::ACCESS_APPROVER && ! $member->isManager()) {
                continue;
            }

            FolderPermission::updateOrCreate(
                ['folder_id' => $folder->id, 'user_id' => $member->id],
                ['access' => $data['newPermissionAccess']]
            );
        }

        $this->newPermissionTeamId = '';
        unset($this->managingFolder, $this->folders);
    }

    public function removeFolderPermission(int $permissionId): void
    {
        $permission = FolderPermission::findOrFail($permissionId);
        $folder = Folder::findOrFail($permission->folder_id);

        Gate::authorize('manage', $folder);

        $permission->delete();
        unset($this->managingFolder, $this->folders);
    }

    public function render()
    {
        return view('livewire.drive.index');
    }
}
