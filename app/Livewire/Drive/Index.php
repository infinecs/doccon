<?php

namespace App\Livewire\Drive;

use App\Livewire\Drive\Concerns\ManagesDocumentControl;
use App\Livewire\Drive\Concerns\ManagesReadConfirmations;
use App\Models\Document;
use App\Models\DocumentAccess;
use App\Models\DocumentActivity;
use App\Models\DocumentComment;
use App\Models\DocumentFlag;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\FolderFlag;
use App\Models\FolderPermission;
use App\Models\FolderPermissionActivity;
use App\Models\ShareLink;
use App\Models\Tag;
use App\Models\Team;
use App\Models\User;
use App\Notifications\DocumentCommented;
use App\Notifications\FolderAccessGranted;
use App\Rules\PdfFile;
use App\Services\ContentIndexer;
use App\Services\ControlledCopies;
use App\Services\DocumentVersioning;
use App\Services\DocumentZip;
use App\Services\PdfStamper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Index extends Component
{
    use ManagesDocumentControl, ManagesReadConfirmations, WithFileUploads;

    /** How often a folder's documents can be set to be reviewed, in months. */
    public const REVIEW_PERIODS = [3 => '3 months', 6 => '6 months', 12 => 'year', 18 => '18 months', 24 => '2 years', 36 => '3 years', 60 => '5 years'];

    public const FOLDER_COLORS = ['red', 'orange', 'amber', 'green', 'teal', 'blue', 'purple', 'pink', 'gray'];

    #[Url(as: 'folder')]
    public ?int $folderId = null;

    /** @var array<int, TemporaryUploadedFile> */
    public array $uploads = [];

    public bool $showNewFolderModal = false;

    public string $newFolderName = '';

    /** Which team a new top-level folder belongs to. */
    public string $newFolderTeamId = '';

    /** The team of the folder whose access window is open. */
    public string $managingFolderTeamId = '';

    public bool $showUploadModal = false;

    public ?int $managingFolderId = null;

    public ?int $reviewPeriodFolderId = null;

    /** Months, "0" for no review dates, or empty to follow the parent folder. */
    public string $reviewPeriod = '';

    public ?int $folderDetailsId = null;

    public ?int $versionHistoryId = null;

    public ?int $newVersionDocumentId = null;

    /** @var TemporaryUploadedFile|null */
    public $newVersionFile = null;

    public string $newVersionChangeType = DocumentVersion::CHANGE_MINOR;

    public string $newVersionNotes = '';

    /** For uploads that share a name with a file already in the folder, which become versions of it. */
    public string $uploadChangeType = DocumentVersion::CHANGE_MINOR;

    public string $uploadNotes = '';

    public ?int $previewDocumentId = null;

    public ?int $commentsDocumentId = null;

    public string $newCommentBody = '';

    public ?int $tagEditorDocumentId = null;

    public string $newTagName = '';

    public string $tagFilter = '';

    public ?string $shareLinksKey = null;

    public ?int $accessHistoryDocumentId = null;

    public string $newSharePassword = '';

    /** The share password currently shown in the share window, for revealedShareLinkId. */
    public ?string $revealedSharePassword = null;

    public ?int $revealedShareLinkId = null;

    public string $newShareExpiresAt = '';

    public string $newShareVisibility = ShareLink::VISIBILITY_PUBLIC;

    /** @var array<int, int> */
    public array $newShareAuthorizedUserIds = [];

    public string $newPermissionUserId = '';

    public string $newPermissionTeamId = '';

    public string $newPermissionAccess = FolderPermission::ACCESS_EDITOR;

    public string $search = '';

    public string $sortBy = 'name';

    public string $sortDirection = 'asc';

    /** @var array<int, string> Composite keys like "folder-3" or "document-12". */
    public array $selected = [];

    public bool $showMoveModal = false;

    public bool $showCopyModal = false;

    /** Composite key like "folder-3" or "document-12". */
    public ?string $organizingKey = null;

    public ?int $destinationFolderId = null;

    public string $folderPickerSearch = '';

    /** @var array<int, string> */
    public array $uploadWarnings = [];

    public ?string $renamingKey = null;

    public string $renamingName = '';

    public bool $showBulkTagModal = false;

    public string $newBulkTagName = '';

    public string $fileTypeFilter = '';

    public string $uploadedAfter = '';

    public string $uploadedBefore = '';

    public string $minSizeKb = '';

    public string $maxSizeKb = '';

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

    /**
     * Drive's top level belongs to no team, so only admins upload there.
     */
    #[Computed]
    public function canUploadHere(): bool
    {
        return $this->currentFolder ? $this->currentFolder->userCanEdit(Auth::user()) : Auth::user()->isAdmin();
    }

    #[Computed]
    public function canCreateFolderHere(): bool
    {
        return $this->canUploadHere || (! $this->currentFolder && $this->folderTeams->isNotEmpty());
    }

    /**
     * The teams this person can make a top-level folder for.
     */
    #[Computed]
    public function folderTeams()
    {
        return Auth::user()->isAdmin() ? $this->allTeams : Auth::user()->teams()->orderBy('name')->get();
    }

    #[Computed]
    public function breadcrumbs(): array
    {
        return $this->currentFolder ? [...$this->currentFolder->ancestors(), $this->currentFolder] : [];
    }

    #[Computed]
    public function isSearching(): bool
    {
        return trim($this->search) !== '';
    }

    #[Computed]
    public function folders()
    {
        $user = Auth::user();
        $term = trim($this->search);

        return Folder::query()
            ->when($this->isSearching, fn ($query) => $query->where('name', 'like', '%'.$term.'%'))
            ->when(! $this->isSearching, fn ($query) => $query->where('parent_id', $this->folderId))
            ->orderBy('name')
            ->withCount(['documents' => fn ($query) => $query->notObsolete(), 'children'])
            ->with([
                'user',
                'team',
                'flags' => fn ($query) => $query->where('user_id', $user->id),
                ...($this->isSearching ? ['parent'] : []),
            ])
            ->get()
            ->each(fn (Folder $folder) => $this->isSearching ? null : $folder->setRelation('parent', $this->currentFolder))
            ->filter(fn (Folder $folder) => $folder->userHasAccess($user))
            ->values();
    }

    #[Computed]
    public function documents()
    {
        $user = Auth::user();
        $term = trim($this->search);

        if (! $this->isSearching) {
            $canApprove = $this->currentFolder ? $this->currentFolder->userCanApprove($user) : $user->canApproveOutsideFolders();

            return Document::query()
                ->withoutContent()
                ->notObsolete()
                ->where('folder_id', $this->folderId)
                ->when(! $canApprove, function ($query) use ($user) {
                    $query->where(function ($query) use ($user) {
                        $query->where('status', Document::STATUS_APPROVED)
                            ->orWhere('user_id', $user->id);
                    });
                })
                ->when($this->tagFilter !== '', fn ($query) => $query->whereHas('tags', fn ($query) => $query->where('tags.id', $this->tagFilter)))
                ->withCount('comments')
                ->with(['user', 'approver', 'latestVersion', 'tags', 'flags' => fn ($query) => $query->where('user_id', $user->id)])
                ->latest()
                ->get()
                ->each(fn (Document $document) => $document->setRelation('folder', $this->currentFolder));
        }

        return Document::query()
            ->notObsolete()
            ->where(function ($query) use ($term) {
                $query->namedLike($term)
                    ->orWhere('content', 'like', '%'.$term.'%');
            })
            ->when($this->tagFilter !== '', fn ($query) => $query->whereHas('tags', fn ($query) => $query->where('tags.id', $this->tagFilter)))
            ->tap(fn ($query) => $this->applyAdvancedFilters($query))
            ->withCount('comments')
            ->with(['user', 'approver', 'latestVersion', 'folder', 'tags', 'flags' => fn ($query) => $query->where('user_id', $user->id)])
            ->latest()
            ->get()
            ->filter(function (Document $document) use ($user) {
                if ($document->folder && ! $document->folder->userHasAccess($user)) {
                    return false;
                }

                $canApprove = $document->folder ? $document->folder->userCanApprove($user) : $user->canApproveOutsideFolders();

                return $canApprove || $document->isApproved() || $document->user_id === $user->id;
            })
            ->values();
    }

    #[Computed]
    public function items()
    {
        $sort = fn ($collection) => match ($this->sortBy) {
            'size' => $collection->sortBy('size', SORT_REGULAR, $this->sortDirection === 'desc'),
            'date' => $collection->sortBy('date', SORT_REGULAR, $this->sortDirection === 'desc'),
            default => $collection->sortBy(fn ($item) => mb_strtolower($item['name']), SORT_REGULAR, $this->sortDirection === 'desc'),
        };

        $folderItems = $this->folders->map(function (Folder $folder) {
            $flag = $folder->flags->first();

            return [
                'type' => 'folder',
                'key' => 'folder-'.$folder->id,
                'model' => $folder,
                'name' => $folder->name,
                'date' => $folder->created_at,
                'size' => -1,
                'is_favorite' => (bool) $flag?->is_favorite,
                'pinned_at' => $flag?->pinned_at,
                'location' => $this->isSearching ? ($folder->parent?->name ?? 'Drive') : null,
            ];
        });

        $pinnedFolders = $folderItems->filter(fn ($item) => $item['pinned_at'] !== null)->sortByDesc('pinned_at')->values();
        $unpinnedFolders = $sort($folderItems->filter(fn ($item) => $item['pinned_at'] === null))->values();

        $searchTerm = trim($this->search);

        $documentItems = $this->documents->map(function (Document $document) use ($searchTerm) {
            $flag = $document->flags->first();

            $matchedInContent = $this->isSearching
                && $searchTerm !== ''
                && stripos("{$document->original_name}\n{$document->title}\n{$document->code}", $searchTerm) === false
                && $document->content !== null
                && stripos($document->content, $searchTerm) !== false;

            return [
                'type' => 'document',
                'key' => 'document-'.$document->id,
                'model' => $document,
                'name' => $document->original_name,
                'date' => $document->created_at,
                'size' => $document->size,
                'is_favorite' => (bool) $flag?->is_favorite,
                'pinned_at' => $flag?->pinned_at,
                'location' => $this->isSearching ? ($document->folder?->name ?? 'Drive') : null,
                'matched_in_content' => $matchedInContent,
                'tags' => $document->tags,
            ];
        });

        $pinnedDocuments = $documentItems->filter(fn ($item) => $item['pinned_at'] !== null)->sortByDesc('pinned_at')->values();
        $unpinnedDocuments = $sort($documentItems->filter(fn ($item) => $item['pinned_at'] === null))->values();

        return $pinnedFolders->concat($unpinnedFolders)->concat($pinnedDocuments)->concat($unpinnedDocuments);
    }

    /**
     * What the page's one right-click menu needs to know about each listed item, by key.
     * "can" only decides which actions are offered; every action checks access itself.
     */
    #[Computed]
    public function menuItems(): array
    {
        $user = Auth::user();
        $allowed = fn (array $abilities, $model) => array_values(array_filter($abilities, fn (string $ability) => $user->can($ability, $model)));

        $toRead = $this->documentsToRead->pluck('id');

        return $this->items->mapWithKeys(function (array $item) use ($user, $allowed, $toRead) {
            $model = $item['model'];

            $details = [
                'key' => $item['key'],
                'id' => $model->id,
                'type' => $item['type'],
                'name' => $item['name'],
                'favorite' => $item['is_favorite'],
                'pinned' => $item['pinned_at'] !== null,
            ];

            if ($model instanceof Folder) {
                return [$item['key'] => $details + [
                    'subtitle' => ($model->parent_id === null ? ($model->team->name ?? 'No team').' · ' : '')."{$model->children_count} folders · {$model->documents_count} files",
                    'url' => route('drive.index', ['folder' => $model->id]),
                    'color' => $model->color,
                    'can' => $allowed(['download', 'manage', 'setReviewPeriod', 'share', 'organize', 'duplicate', 'delete'], $model),
                ]];
            }

            $can = $allowed(['download', 'tag', 'addVersion', 'share', 'organize', 'requestReading', 'duplicate', 'delete', 'editDetails', 'makeObsolete'], $model);

            if ($model->isRejected() && in_array('organize', $can, true)) {
                $can[] = 'resubmit';
            }

            if ($model->reviewDueAt() && $user->can('completeReview', $model)) {
                $can[] = 'completeReview';
            }

            return [$item['key'] => $details + [
                'subtitle' => "Version {$model->version_label} · ".($model->size >= 1024 * 1024
                    ? number_format($model->size / 1024 / 1024, 1).' MB'
                    : number_format($model->size / 1024, 1).' KB'),
                'url' => in_array('download', $can, true)
                    ? route('documents.download', $model)
                    : route('drive.index', $model->folder_id ? ['folder' => $model->folder_id] : []),
                'extension' => Str::lower(pathinfo($model->original_name, PATHINFO_EXTENSION)),
                'previewable' => $model->isPreviewable(),
                'comments' => $model->comments_count,
                'to_read' => $toRead->contains($model->id),
                'can' => $can,
            ]];
        })->all();
    }

    #[Computed]
    public function managingFolder(): ?Folder
    {
        return $this->managingFolderId
            ? Folder::with(['permissions.user', 'permissions.team'])->find($this->managingFolderId)
            : null;
    }

    /**
     * The parent folder whose access list the folder being managed currently follows,
     * or null if it has its own list or is open to everyone.
     */
    #[Computed]
    public function managingFolderInheritsFrom(): ?Folder
    {
        $source = $this->managingFolder?->accessSource();

        return $source && ! $source->is($this->managingFolder) ? $source : null;
    }

    #[Computed]
    public function folderDetailsAccessSource(): ?Folder
    {
        return $this->folderDetails?->accessSource()?->load(['permissions.user', 'permissions.team']);
    }

    #[Computed]
    public function folderDetails(): ?Folder
    {
        return $this->folderDetailsId
            ? Folder::with(['user', 'parent', 'permissions.user', 'permissions.team'])
                ->withCount(['documents' => fn ($query) => $query->notObsolete(), 'children'])
                ->find($this->folderDetailsId)
            : null;
    }

    #[Computed]
    public function folderDetailsActivities()
    {
        return $this->folderDetailsId
            ? DocumentActivity::where('folder_id', $this->folderDetailsId)
                ->with('user')
                ->latest()
                ->limit(50)
                ->get()
            : collect();
    }

    #[Computed]
    public function folderDetailsPermissionActivities()
    {
        return $this->folderDetailsId
            ? FolderPermissionActivity::where('folder_id', $this->folderDetailsId)
                ->with('actor')
                ->latest()
                ->limit(50)
                ->get()
            : collect();
    }

    #[Computed]
    public function versionHistoryDocument(): ?Document
    {
        return $this->versionHistoryId ? Document::find($this->versionHistoryId) : null;
    }

    #[Computed]
    public function newVersionDocument(): ?Document
    {
        return $this->newVersionDocumentId ? Document::find($this->newVersionDocumentId) : null;
    }

    /**
     * Files already in this folder that the chosen uploads would add a version to.
     */
    #[Computed]
    public function uploadReplacements()
    {
        $names = collect($this->uploads)->map(fn (TemporaryUploadedFile $upload) => $upload->getClientOriginalName());

        return $names->isEmpty()
            ? collect()
            : Document::withoutContent()->notObsolete()->where('folder_id', $this->folderId)->whereIn('original_name', $names)->get()
                ->filter(fn (Document $document) => Gate::allows('organize', $document))
                ->values();
    }

    #[Computed]
    public function versionHistoryVersions()
    {
        $document = $this->versionHistoryDocument;

        if (! $document) {
            return collect();
        }

        $seesUnapproved = Gate::allows('viewUnapproved', $document);

        return $document->versions()->with(['uploadedBy', 'reviewer'])->get()
            ->filter(fn (DocumentVersion $version) => $seesUnapproved || $version->isApproved())
            ->values();
    }

    #[Computed]
    public function previewDocument(): ?Document
    {
        return $this->previewDocumentId ? Document::find($this->previewDocumentId) : null;
    }

    #[Computed]
    public function commentsDocument(): ?Document
    {
        return $this->commentsDocumentId ? Document::find($this->commentsDocumentId) : null;
    }

    #[Computed]
    public function documentComments()
    {
        return $this->commentsDocumentId
            ? DocumentComment::where('document_id', $this->commentsDocumentId)->with('user')->oldest()->get()
            : collect();
    }

    #[Computed]
    public function tagEditorDocument(): ?Document
    {
        return $this->tagEditorDocumentId
            ? Document::with('tags')->find($this->tagEditorDocumentId)
            : null;
    }

    #[Computed]
    public function allTags()
    {
        return Tag::query()->orderBy('name')->get();
    }

    #[Computed]
    public function shareLinksModel(): Document|Folder|null
    {
        if (! $this->shareLinksKey) {
            return null;
        }

        [$type, $id] = explode('-', $this->shareLinksKey, 2);

        return $type === 'folder' ? Folder::find($id) : Document::find($id);
    }

    #[Computed]
    public function shareLinksList()
    {
        if (! $this->shareLinksModel) {
            return collect();
        }

        return $this->shareLinksModel->shareLinks()->with('authorizedUsers')->get();
    }

    #[Computed]
    public function accessHistoryDocument(): ?Document
    {
        return $this->accessHistoryDocumentId ? Document::find($this->accessHistoryDocumentId) : null;
    }

    #[Computed]
    public function accessHistoryList()
    {
        if (! $this->accessHistoryDocumentId) {
            return collect();
        }

        return DocumentAccess::where('document_id', $this->accessHistoryDocumentId)
            ->with('user')
            ->latest()
            ->limit(100)
            ->get();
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
        $this->selected = [];
        $this->search = '';
        unset($this->breadcrumbs, $this->currentFolder, $this->folders, $this->documents, $this->items);
    }

    public function updatedSearch(): void
    {
        $this->selected = [];
        unset($this->folders, $this->documents, $this->items);
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->reset('fileTypeFilter', 'uploadedAfter', 'uploadedBefore', 'minSizeKb', 'maxSizeKb');
        unset($this->folders, $this->documents, $this->items);
    }

    public function updatedTagFilter(): void
    {
        $this->selected = [];
        unset($this->documents, $this->items);
    }

    public function updatedFileTypeFilter(): void
    {
        $this->resetSearchFilterState();
    }

    public function updatedUploadedAfter(): void
    {
        $this->resetSearchFilterState();
    }

    public function updatedUploadedBefore(): void
    {
        $this->resetSearchFilterState();
    }

    public function updatedMinSizeKb(): void
    {
        $this->resetSearchFilterState();
    }

    public function updatedMaxSizeKb(): void
    {
        $this->resetSearchFilterState();
    }

    protected function resetSearchFilterState(): void
    {
        $this->selected = [];
        unset($this->documents, $this->items);
    }

    /**
     * Advanced search filters (file type, upload date range, size range) — only
     * meaningful while searching, applied on top of the name/content match.
     */
    protected function applyAdvancedFilters($query): void
    {
        $query
            ->when($this->fileTypeFilter !== '', function ($query) {
                match ($this->fileTypeFilter) {
                    'pdf' => $query->where('mime_type', 'application/pdf'),
                    'image' => $query->where('mime_type', 'like', 'image/%'),
                    'docx' => $query->where('mime_type', Document::MIME_DOCX),
                    'text' => $query->where('mime_type', 'like', 'text/%'),
                    default => null,
                };
            })
            ->when($this->uploadedAfter !== '', fn ($query) => $query->whereDate('created_at', '>=', $this->uploadedAfter))
            ->when($this->uploadedBefore !== '', fn ($query) => $query->whereDate('created_at', '<=', $this->uploadedBefore))
            ->when(is_numeric($this->minSizeKb), fn ($query) => $query->where('size', '>=', (float) $this->minSizeKb * 1024))
            ->when(is_numeric($this->maxSizeKb), fn ($query) => $query->where('size', '<=', (float) $this->maxSizeKb * 1024));
    }

    #[Computed]
    public function isFilteringSearch(): bool
    {
        return $this->fileTypeFilter !== ''
            || $this->uploadedAfter !== ''
            || $this->uploadedBefore !== ''
            || $this->minSizeKb !== ''
            || $this->maxSizeKb !== '';
    }

    public function sortByField(string $field): void
    {
        if ($this->sortBy === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $field;
            $this->sortDirection = 'asc';
        }

        unset($this->items);
    }

    public function deleteSelected(): void
    {
        $skipped = 0;

        foreach ($this->selected as $key) {
            [$type, $id] = explode('-', $key, 2);

            if ($type === 'folder') {
                $folder = Folder::withCount('documents', 'children')->find($id);

                if (! $folder || ! Gate::allows('delete', $folder) || $folder->documents_count > 0 || $folder->children_count > 0) {
                    $skipped++;

                    continue;
                }

                $folder->update(['deleted_by' => Auth::id()]);
                $folder->delete();
            } else {
                $document = Document::find($id);

                if (! $document || ! Gate::allows('delete', $document)) {
                    $skipped++;

                    continue;
                }

                DocumentActivity::create([
                    'folder_id' => $document->folder_id,
                    'document_id' => $document->id,
                    'document_name' => $document->original_name,
                    'action' => DocumentActivity::ACTION_DELETED,
                    'user_id' => Auth::id(),
                ]);

                $document->update(['deleted_by' => Auth::id()]);
                $document->delete();
            }
        }

        $this->selected = [];
        unset($this->folders, $this->documents, $this->items);

        if ($skipped > 0) {
            $this->addError('folder', "Skipped {$skipped} item(s) that can't be deleted (no permission, or a non-empty folder).");
        }
    }

    public function createFolder(): void
    {
        $topLevel = $this->folderId === null;
        $isAdmin = Auth::user()->isAdmin();

        if ($topLevel) {
            abort_unless($this->canCreateFolderHere, 403);

            if (! $isAdmin && $this->folderTeams->count() === 1) {
                $this->newFolderTeamId = (string) $this->folderTeams->first()->id;
            }
        } else {
            $this->authorizeDestination($this->folderId);
        }

        $data = $this->validate([
            'newFolderName' => ['required', 'string', 'max:255'],
            'newFolderTeamId' => $topLevel ? [$isAdmin ? 'nullable' : 'required', Rule::in($this->folderTeams->pluck('id'))] : [],
        ], ['newFolderTeamId.*' => 'Choose one of your teams.']);
        if (Folder::where('parent_id', $this->folderId)->where('name', $data['newFolderName'])->exists()) {
            $this->addError('newFolderName', 'A folder with this name already exists here.');

            return;
        }

        Folder::create([
            'parent_id' => $this->folderId,
            'team_id' => $topLevel ? ($data['newFolderTeamId'] ?: null) : null,
            'user_id' => Auth::id(),
            'name' => $data['newFolderName'],
        ]);

        $this->reset('newFolderName', 'newFolderTeamId', 'showNewFolderModal');
        unset($this->folders, $this->items);
    }

    public function deleteFolder(int $id): void
    {
        $folder = Folder::withCount('documents', 'children')->findOrFail($id);

        Gate::authorize('delete', $folder);

        if ($folder->documents_count > 0 || $folder->children_count > 0) {
            $this->addError('folder', $folder->children_count === 0 && ! $folder->documents()->notObsolete()->exists()
                ? 'This folder still holds obsolete documents, which are kept on record. See them in the Document list.'
                : 'Only empty folders can be deleted.');

            return;
        }

        $folder->update(['deleted_by' => Auth::id()]);
        $folder->delete();
        unset($this->folders, $this->items);
    }

    public function toggleFavorite(int $id): void
    {
        $folder = Folder::findOrFail($id);
        Gate::authorize('flag', $folder);

        $flag = FolderFlag::firstOrNew(['folder_id' => $folder->id, 'user_id' => Auth::id()]);
        $flag->is_favorite = ! $flag->is_favorite;
        $flag->save();

        unset($this->folders, $this->items);
    }

    public function togglePin(int $id): void
    {
        $folder = Folder::findOrFail($id);
        Gate::authorize('flag', $folder);

        $flag = FolderFlag::firstOrNew(['folder_id' => $folder->id, 'user_id' => Auth::id()]);
        $flag->pinned_at = $flag->pinned_at ? null : now();
        $flag->save();

        unset($this->folders, $this->items);
    }

    public function toggleDocumentFavorite(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('flag', $document);

        $flag = DocumentFlag::firstOrNew(['document_id' => $document->id, 'user_id' => Auth::id()]);
        $flag->is_favorite = ! $flag->is_favorite;
        $flag->save();

        unset($this->documents, $this->items);
    }

    public function toggleDocumentPin(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('flag', $document);

        $flag = DocumentFlag::firstOrNew(['document_id' => $document->id, 'user_id' => Auth::id()]);
        $flag->pinned_at = $flag->pinned_at ? null : now();
        $flag->save();

        unset($this->documents, $this->items);
    }

    public function setFolderColor(int $id, ?string $color): void
    {
        $folder = Folder::findOrFail($id);
        Gate::authorize('organize', $folder);

        abort_unless($color === null || in_array($color, self::FOLDER_COLORS, true), 422);

        $folder->update(['color' => $color]);

        unset($this->folders, $this->items);
    }

    public function bulkDownload()
    {
        abort_if(count($this->selected) === 0, 400);

        $user = Auth::user();
        $zip = new DocumentZip(ControlledCopies::readerName($user));
        $usedNames = [];
        $added = 0;

        foreach ($this->selected as $key) {
            [$type, $id] = explode('-', $key, 2);

            if ($type === 'folder') {
                $folder = Folder::find($id);

                if (! $folder || ! Gate::allows('download', $folder)) {
                    continue;
                }

                $this->addFolderToZip($zip, $folder, $this->uniqueZipEntryName($usedNames, $folder->name), $user);
                $added++;
            } else {
                $document = Document::find($id);

                if (! $document || ! Gate::allows('download', $document) || ! Storage::disk('local')->exists($document->path)) {
                    continue;
                }

                $zip->addDocument($document, $this->uniqueZipEntryName($usedNames, $document->original_name));
                $added++;
            }
        }

        abort_if($added === 0, 403, "You don't have permission to download the selected item(s).");

        $zipName = count($this->selected) === 1
            ? ($usedNames[0] ?? 'download').'.zip'
            : 'drive-export-'.now()->format('Y-m-d').'.zip';

        return $zip->download($zipName);
    }

    /**
     * Keep sibling entry names unique inside a zip (top-level documents/folders can
     * collide, e.g. two files both named "report.pdf").
     */
    protected function uniqueZipEntryName(array &$usedNames, string $name): string
    {
        $original = $name;
        $counter = 2;

        while (in_array($name, $usedNames, true)) {
            $extension = pathinfo($original, PATHINFO_EXTENSION);
            $base = $extension ? Str::beforeLast($original, '.'.$extension) : $original;
            $name = $extension ? "{$base} ({$counter}).{$extension}" : "{$base} ({$counter})";
            $counter++;
        }

        $usedNames[] = $name;

        return $name;
    }

    public function downloadFolder(int $id)
    {
        $folder = Folder::findOrFail($id);
        Gate::authorize('download', $folder);

        $zip = new DocumentZip(ControlledCopies::readerName(Auth::user()));
        $this->addFolderToZip($zip, $folder, $folder->name, Auth::user());

        return $zip->download($folder->name.'.zip');
    }

    protected function addFolderToZip(DocumentZip $zip, Folder $folder, string $path, User $user): void
    {
        $zip->addFolder($path);

        $canApprove = $folder->userCanApprove($user);

        $documents = Document::query()
            ->withoutContent()
            ->notObsolete()
            ->where('folder_id', $folder->id)
            ->when(! $canApprove, fn ($query) => $query->where(function ($query) use ($user) {
                $query->where('status', Document::STATUS_APPROVED)->orWhere('user_id', $user->id);
            }))
            ->get();

        foreach ($documents as $document) {
            $document->setRelation('folder', $folder);

            if (Gate::forUser($user)->allows('download', $document)) {
                $zip->addDocument($document, $path.'/'.$document->original_name);
            }
        }

        $children = Folder::where('parent_id', $folder->id)->get()->filter(fn (Folder $child) => $child->userHasAccess($user));

        foreach ($children as $child) {
            $this->addFolderToZip($zip, $child, $path.'/'.$child->name, $user);
        }
    }

    #[Computed]
    public function destinationFolders()
    {
        $user = Auth::user();
        $excludeIds = [];

        if ($this->organizingKey) {
            [$type, $id] = explode('-', $this->organizingKey, 2);

            if ($type === 'folder' && ($folder = Folder::find($id))) {
                $excludeIds = [$folder->id, ...$folder->descendantIds()];
            }
        }

        return Folder::query()
            ->when($this->folderPickerSearch !== '', fn ($query) => $query->where('name', 'like', '%'.$this->folderPickerSearch.'%'))
            ->orderBy('name')
            ->get()
            ->filter(fn (Folder $folder) => $folder->userCanEdit($user) && ! in_array($folder->id, $excludeIds, true))
            ->values();
    }

    public function openMoveModal(string $key): void
    {
        [$type, $id] = explode('-', $key, 2);
        $model = $type === 'folder' ? Folder::findOrFail($id) : Document::findOrFail($id);
        Gate::authorize('organize', $model);

        $this->organizingKey = $key;
        $this->destinationFolderId = null;
        $this->folderPickerSearch = '';
        $this->showMoveModal = true;
        unset($this->destinationFolders);
    }

    public function openCopyModal(string $key): void
    {
        [$type, $id] = explode('-', $key, 2);
        $model = $type === 'folder' ? Folder::findOrFail($id) : Document::findOrFail($id);
        Gate::authorize('download', $model);

        $this->organizingKey = $key;
        $this->destinationFolderId = null;
        $this->folderPickerSearch = '';
        $this->showCopyModal = true;
        unset($this->destinationFolders);
    }

    public function closeOrganizeModal(): void
    {
        $this->showMoveModal = false;
        $this->showCopyModal = false;
        $this->organizingKey = null;
        $this->destinationFolderId = null;
    }

    public function moveItemToFolder(string $key, int $destinationFolderId): void
    {
        $this->moveSingleItemToFolder($key, $destinationFolderId, throwOnForbidden: true);

        $this->selected = [];
        unset($this->folders, $this->documents, $this->items);
    }

    /**
     * Drag-and-drop of a multi-selection: every selected item (not just the one
     * physically grabbed) moves to the drop target together. Items the user isn't
     * allowed to move are silently skipped rather than aborting the whole batch,
     * matching the other bulk actions (bulkDelete, bulkSuspend, etc.).
     *
     * @param  array<int, string>  $keys
     */
    public function moveItemsToFolder(array $keys, int $destinationFolderId): void
    {
        $skipped = 0;

        foreach ($keys as $key) {
            if (! $this->moveSingleItemToFolder($key, $destinationFolderId, throwOnForbidden: false)) {
                $skipped++;
            }
        }

        $this->selected = [];
        unset($this->folders, $this->documents, $this->items);

        if ($skipped > 0) {
            $this->addError('folder', "Skipped {$skipped} item(s) you don't have permission to move.");
        }
    }

    protected function moveSingleItemToFolder(string $key, int $destinationFolderId, bool $throwOnForbidden): bool
    {
        [$type, $id] = explode('-', $key, 2);

        if ($type === 'folder' && (int) $id === $destinationFolderId) {
            return true;
        }

        $destination = Folder::findOrFail($destinationFolderId);

        if ($throwOnForbidden) {
            Gate::authorize('contribute', $destination);
        } elseif (! Gate::allows('contribute', $destination)) {
            return false;
        }

        if ($type === 'folder') {
            $folder = Folder::findOrFail($id);

            if ($throwOnForbidden) {
                Gate::authorize('organize', $folder);
            } elseif (! Gate::allows('organize', $folder)) {
                return false;
            }

            $invalidIds = [$folder->id, ...$folder->descendantIds()];

            if (in_array($destinationFolderId, $invalidIds, true) || $folder->parent_id === $destinationFolderId) {
                return true;
            }

            if (Folder::where('parent_id', $destinationFolderId)->where('name', $folder->name)->where('id', '!=', $folder->id)->exists()) {
                $this->addError('folder', 'A folder with this name already exists in the destination.');

                return false;
            }

            $folder->moveTo($destinationFolderId);
        } else {
            $document = Document::findOrFail($id);

            if ($throwOnForbidden) {
                Gate::authorize('organize', $document);
            } elseif (! Gate::allows('organize', $document)) {
                return false;
            }

            if ($document->folder_id === $destinationFolderId) {
                return true;
            }

            $document->update(['folder_id' => $destinationFolderId]);
        }

        return true;
    }

    /**
     * Putting something into a folder needs edit access to it, however it gets there.
     * Drive's top level is for admins.
     */
    protected function authorizeDestination(?int $folderId): void
    {
        if ($folderId !== null) {
            Gate::authorize('contribute', Folder::findOrFail($folderId));
        } else {
            abort_unless(Auth::user()->isAdmin(), 403);
        }
    }

    public function confirmMove(): void
    {
        if ($this->destinationFolderId === null && ! Auth::user()->isAdmin()) {
            $this->addError('destinationFolderId', 'Choose a folder.');

            return;
        }

        [$type, $id] = explode('-', $this->organizingKey, 2);
        $destinationId = $this->destinationFolderId;
        $this->authorizeDestination($destinationId);

        if ($type === 'folder') {
            $folder = Folder::findOrFail($id);
            Gate::authorize('organize', $folder);

            $invalidIds = [$folder->id, ...$folder->descendantIds()];

            if ($destinationId !== null && in_array($destinationId, $invalidIds, true)) {
                $this->addError('destinationFolderId', "Can't move a folder into itself or one of its own subfolders.");

                return;
            }

            if (Folder::where('parent_id', $destinationId)->where('name', $folder->name)->where('id', '!=', $folder->id)->exists()) {
                $this->addError('destinationFolderId', 'A folder with this name already exists in the destination.');

                return;
            }

            $folder->moveTo($destinationId);
        } else {
            $document = Document::findOrFail($id);
            Gate::authorize('organize', $document);

            $document->update(['folder_id' => $destinationId]);
        }

        $this->closeOrganizeModal();
        unset($this->folders, $this->documents, $this->items);
    }

    public function confirmCopy(): void
    {
        if ($this->destinationFolderId === null && ! Auth::user()->isAdmin()) {
            $this->addError('destinationFolderId', 'Choose a folder.');

            return;
        }

        [$type, $id] = explode('-', $this->organizingKey, 2);
        $user = Auth::user();
        $this->authorizeDestination($this->destinationFolderId);

        if ($type === 'folder') {
            $folder = Folder::findOrFail($id);
            Gate::authorize('download', $folder);

            $this->duplicateFolderTree($folder, $this->destinationFolderId, $user);
        } else {
            $document = Document::findOrFail($id);
            Gate::authorize('download', $document);
            abort_if($document->isObsolete(), 403);

            $this->copyDocumentRecord($document, $this->destinationFolderId, $this->uniqueDocumentName($document->original_name, $this->destinationFolderId), $user);
        }

        $this->closeOrganizeModal();
        unset($this->folders, $this->documents, $this->items);
    }

    public function startRename(string $key): void
    {
        [$type, $id] = explode('-', $key, 2);
        $model = $type === 'folder' ? Folder::findOrFail($id) : Document::findOrFail($id);
        Gate::authorize('organize', $model);

        $this->renamingKey = $key;
        $this->renamingName = $model instanceof Folder ? $model->name : $model->original_name;
    }

    public function cancelRename(): void
    {
        $this->renamingKey = null;
        $this->renamingName = '';
    }

    public function saveRename(): void
    {
        abort_unless($this->renamingKey, 404);
        [$type, $id] = explode('-', $this->renamingKey, 2);
        $model = $type === 'folder' ? Folder::findOrFail($id) : Document::findOrFail($id);
        Gate::authorize('organize', $model);

        $data = $this->validate([
            'renamingName' => ['required', 'string', 'max:255'],
        ]);

        $name = trim($data['renamingName']);

        if ($model instanceof Folder) {
            if (Folder::where('parent_id', $model->parent_id)->where('name', $name)->where('id', '!=', $model->id)->exists()) {
                $this->addError('renamingName', 'A folder with this name already exists here.');

                return;
            }

            $model->update(['name' => $name]);
        } else {
            $model->update(['original_name' => $name]);
        }

        $this->renamingKey = null;
        $this->renamingName = '';
        unset($this->folders, $this->documents, $this->items);
    }

    public function duplicateFolder(int $id): void
    {
        $folder = Folder::findOrFail($id);
        Gate::authorize('duplicate', $folder);

        $this->duplicateFolderTree($folder, $folder->parent_id, Auth::user());

        unset($this->folders, $this->items);
    }

    public function duplicateDocument(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('duplicate', $document);

        $user = Auth::user();
        $this->copyDocumentRecord($document, $document->folder_id, $this->uniqueDocumentName($document->original_name, $document->folder_id), $user);

        unset($this->documents, $this->items);
    }

    protected function duplicateFolderTree(Folder $source, ?int $destinationParentId, User $user): Folder
    {
        $children = Folder::where('parent_id', $source->id)->get()->filter(fn (Folder $child) => $child->userHasAccess($user));

        $copy = Folder::create([
            'parent_id' => $destinationParentId,
            'team_id' => $destinationParentId === null ? $source->teamFolder()?->team_id : null,
            'user_id' => $user->id,
            'name' => $this->uniqueFolderName($source->name, $destinationParentId),
            'color' => $source->color,
        ]);

        // Only copy what this person can already download: the copy belongs to them.
        foreach ($source->documents()->notObsolete()->get() as $document) {
            if (Gate::forUser($user)->allows('download', $document)) {
                $this->copyDocumentRecord($document, $copy->id, $document->original_name, $user);
            }
        }

        foreach ($children as $child) {
            $this->duplicateFolderTree($child, $copy->id, $user);
        }

        return $copy;
    }

    protected function copyDocumentRecord(Document $source, ?int $folderId, string $name, User $user): Document
    {
        $extension = pathinfo($source->path, PATHINFO_EXTENSION);
        $newPath = 'documents/'.Str::uuid().($extension !== '' ? '.'.$extension : '');
        Storage::disk('local')->copy($source->path, $newPath);

        return Document::create([
            'folder_id' => $folderId,
            'user_id' => $user->id,
            'original_name' => $name,
            'path' => $newPath,
            'mime_type' => $source->mime_type,
            'size' => $source->size,
            'status' => Document::STATUS_PENDING,
        ]);
    }

    protected function uniqueFolderName(string $name, ?int $parentId): string
    {
        $base = $name;
        $suffix = 0;

        while (Folder::where('parent_id', $parentId)->where('name', $name)->exists()) {
            $suffix++;
            $name = $suffix === 1 ? "{$base} (copy)" : "{$base} (copy {$suffix})";
        }

        return $name;
    }

    protected function uniqueDocumentName(string $name, ?int $folderId): string
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $base = $extension !== '' ? substr($name, 0, -(strlen($extension) + 1)) : $name;
        $suffix = 0;
        $candidate = $name;

        while (Document::where('folder_id', $folderId)->where('original_name', $candidate)->exists()) {
            $suffix++;
            $label = $suffix === 1 ? "{$base} (copy)" : "{$base} (copy {$suffix})";
            $candidate = $extension !== '' ? "{$label}.{$extension}" : $label;
        }

        return $candidate;
    }

    public function uploadFiles(): void
    {
        $this->authorizeDestination($this->folderId);

        try {
            $this->validate([
                'uploads.*' => ['required', 'file', 'max:51200', new PdfFile],
                ...$this->changeRules('uploadChangeType', 'uploadNotes'),
            ], attributes: ['uploadChangeType' => 'kind of change', 'uploadNotes' => 'comment']);
        } catch (ValidationException $exception) {
            if (! $this->showUploadModal) {
                // Dropped on the page: the next drop shouldn't bring the refused files along.
                $this->reset('uploads');
            }

            throw $exception;
        }

        $this->uploadWarnings = [];

        foreach ($this->uploads as $upload) {
            $existing = Document::notObsolete()
                ->where('folder_id', $this->folderId)
                ->where('original_name', $upload->getClientOriginalName())
                ->first();

            if ($existing) {
                $this->addDocumentVersion($existing, $upload, $this->uploadChangeType, $this->uploadNotes);

                continue;
            }

            $hash = hash_file('sha256', $upload->getRealPath());
            $duplicate = $this->findVisibleDuplicate($hash);

            $path = $this->storePdf($upload);
            $autoApproved = Auth::user()->isSuperAdmin();

            $document = Document::create([
                'folder_id' => $this->folderId,
                'user_id' => Auth::id(),
                'original_name' => $upload->getClientOriginalName(),
                'path' => $path,
                'mime_type' => 'application/pdf',
                'size' => $upload->getSize(),
                'content_hash' => $hash,
                'status' => $autoApproved ? Document::STATUS_APPROVED : Document::STATUS_PENDING,
                'approved_at' => $autoApproved ? now() : null,
            ]);

            if ($duplicate) {
                $this->uploadWarnings[] = "\"{$document->original_name}\" looks identical to \"{$duplicate->original_name}\" (".($duplicate->folder->name ?? 'Drive root').').';
            }

            app(ContentIndexer::class)->indexNewFile($document);

            DocumentActivity::create([
                'folder_id' => $this->folderId,
                'document_id' => $document->id,
                'document_name' => $document->original_name,
                'action' => DocumentActivity::ACTION_UPLOADED,
                'user_id' => Auth::id(),
            ]);

            if (! $autoApproved) {
                app(DocumentVersioning::class)->notifyApprovers($document);
            }
        }

        $this->reset('uploads', 'showUploadModal', 'uploadChangeType', 'uploadNotes');
        unset($this->documents, $this->items);
    }

    /**
     * Published standards are often locked by their publisher. They're still welcome, but
     * whoever adds one should know that copies of it won't say who took them.
     */
    protected function storePdf(TemporaryUploadedFile $upload): string
    {
        if (app(PdfStamper::class)->isEncrypted($upload->getRealPath())) {
            $this->uploadWarnings[] = "\"{$upload->getClientOriginalName()}\" is a protected PDF, so previews and downloads of it can't be watermarked.";
        }

        return $upload->storeAs('documents', Str::random(40).'.pdf', 'local');
    }

    public function dismissUploadWarnings(): void
    {
        $this->uploadWarnings = [];
    }

    /**
     * The most recent other document with identical content that the uploader is
     * allowed to see, if any — used to warn about redundant uploads without blocking them.
     */
    protected function findVisibleDuplicate(string $hash): ?Document
    {
        return Document::notObsolete()
            ->where('content_hash', $hash)
            ->with('folder')
            ->latest()
            ->get()
            ->first(fn (Document $candidate) => Gate::allows('view', $candidate));
    }

    /**
     * Uploading a file whose name matches an existing document in the same folder adds a
     * version to it instead of creating a duplicate.
     */
    protected function addDocumentVersion(Document $document, TemporaryUploadedFile $upload, string $changeType, string $notes): void
    {
        Gate::authorize('organize', $document);

        app(DocumentVersioning::class)->submit(
            $document,
            $this->storePdf($upload),
            'application/pdf',
            $upload->getSize(),
            Auth::user(),
            $changeType,
            trim($notes) ?: null,
        );

        DocumentActivity::create([
            'folder_id' => $document->folder_id,
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'action' => DocumentActivity::ACTION_VERSIONED,
            'user_id' => Auth::id(),
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function changeRules(string $typeField, string $notesField): array
    {
        return [
            $typeField => ['required', 'in:'.DocumentVersion::CHANGE_MINOR.','.DocumentVersion::CHANGE_MAJOR],
            $notesField => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function openNewVersion(int $id): void
    {
        Gate::authorize('addVersion', Document::findOrFail($id));

        $this->closeNewVersion();
        $this->newVersionDocumentId = $id;
    }

    public function closeNewVersion(): void
    {
        $this->reset('newVersionDocumentId', 'newVersionFile', 'newVersionChangeType', 'newVersionNotes');
        $this->resetErrorBag(['newVersionFile', 'newVersionChangeType', 'newVersionNotes']);
        unset($this->newVersionDocument);
    }

    /**
     * The "Add new version" action: the chosen file becomes the document's latest version
     * whatever it's called, and the document keeps its own name.
     */
    public function saveNewVersion(): void
    {
        $document = Document::findOrFail($this->newVersionDocumentId);
        Gate::authorize('addVersion', $document);

        $this->validate(
            ['newVersionFile' => ['required', 'file', 'max:51200', new PdfFile], ...$this->changeRules('newVersionChangeType', 'newVersionNotes')],
            ['newVersionFile.required' => 'Choose a file first.', 'newVersionFile.max' => 'The file must not be larger than 50MB.'],
            ['newVersionChangeType' => 'kind of change', 'newVersionNotes' => 'comment'],
        );

        $this->uploadWarnings = [];
        $this->addDocumentVersion($document, $this->newVersionFile, $this->newVersionChangeType, $this->newVersionNotes);

        $this->closeNewVersion();
        unset($this->documents, $this->items);
    }

    public function openVersionHistory(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('view', $document);

        $this->versionHistoryId = $id;
    }

    public function closeVersionHistory(): void
    {
        $this->versionHistoryId = null;
    }

    public function openPreview(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('view', $document);

        $this->versionHistoryId = null;
        $this->previewDocumentId = $id;

        DocumentAccess::create([
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'user_id' => Auth::id(),
            'action' => DocumentAccess::ACTION_VIEWED,
        ]);
    }

    public function closePreview(): void
    {
        $this->previewDocumentId = null;
    }

    public function openComments(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('view', $document);

        $this->commentsDocumentId = $id;
        $this->newCommentBody = '';
    }

    public function closeComments(): void
    {
        $this->commentsDocumentId = null;
        $this->newCommentBody = '';
    }

    public function addComment(): void
    {
        $document = Document::findOrFail($this->commentsDocumentId);
        Gate::authorize('comment', $document);

        $this->validate([
            'newCommentBody' => ['required', 'string', 'max:2000'],
        ]);

        $comment = DocumentComment::create([
            'document_id' => $document->id,
            'user_id' => Auth::id(),
            'body' => $this->newCommentBody,
        ]);

        if ($document->user_id !== Auth::id()) {
            rescue(fn () => $document->user->notify(new DocumentCommented($comment)));
        }

        $this->newCommentBody = '';
        unset($this->documentComments);
    }

    public function deleteComment(int $id): void
    {
        $comment = DocumentComment::findOrFail($id);

        abort_unless($comment->user_id === Auth::id() || Auth::user()->isAdmin(), 403);

        $comment->delete();
        unset($this->documentComments);
    }

    public function openTagEditor(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('tag', $document);

        $this->tagEditorDocumentId = $id;
        $this->newTagName = '';
    }

    public function closeTagEditor(): void
    {
        $this->tagEditorDocumentId = null;
        $this->newTagName = '';
    }

    public function addTag(): void
    {
        $document = Document::findOrFail($this->tagEditorDocumentId);
        Gate::authorize('tag', $document);

        $this->validate([
            'newTagName' => ['required', 'string', 'max:40'],
        ]);

        $tag = $this->findOrCreateTag($this->newTagName);

        $document->tags()->syncWithoutDetaching([$tag->id]);

        $this->newTagName = '';
        unset($this->tagEditorDocument, $this->allTags, $this->documents, $this->items);
    }

    public function removeTag(int $tagId): void
    {
        $document = Document::findOrFail($this->tagEditorDocumentId);
        Gate::authorize('tag', $document);

        $document->tags()->detach($tagId);

        unset($this->tagEditorDocument, $this->documents, $this->items);
    }

    public function openBulkTag(): void
    {
        $this->showBulkTagModal = true;
        $this->newBulkTagName = '';
    }

    public function closeBulkTag(): void
    {
        $this->showBulkTagModal = false;
        $this->newBulkTagName = '';
    }

    /**
     * Apply one tag to every selected document at once. Folders in the selection
     * (which have no tags) and documents the user isn't allowed to tag are
     * silently skipped rather than aborting the whole batch.
     */
    public function applyBulkTag(): void
    {
        $this->validate([
            'newBulkTagName' => ['required', 'string', 'max:40'],
        ]);

        $tag = $this->findOrCreateTag($this->newBulkTagName);
        $applied = 0;

        foreach ($this->selected as $key) {
            [$type, $id] = explode('-', $key, 2);

            if ($type !== 'document') {
                continue;
            }

            $document = Document::find($id);

            if ($document && Gate::allows('tag', $document)) {
                $document->tags()->syncWithoutDetaching([$tag->id]);
                $applied++;
            }
        }

        $this->showBulkTagModal = false;
        $this->newBulkTagName = '';
        $this->selected = [];
        unset($this->allTags, $this->documents, $this->items);

        if ($applied === 0) {
            $this->addError('newBulkTagName', 'No documents in the selection could be tagged.');
        }
    }

    protected function findOrCreateTag(string $name): Tag
    {
        $name = trim($name);

        return Tag::query()->whereRaw('LOWER(name) = ?', [Str::lower($name)])->first()
            ?? Tag::create([
                'name' => $name,
                'color' => Tag::COLORS[array_rand(Tag::COLORS)],
                'created_by' => Auth::id(),
            ]);
    }

    /**
     * The "Copy link" action for owners/admins: hand back the URL of a working link
     * they made earlier (so they already have its password), otherwise create one with
     * a generated password and open the share window to show that password once.
     */
    public function copyShareLink(string $key): void
    {
        [$type, $id] = explode('-', $key, 2);
        $model = $type === 'folder' ? Folder::findOrFail($id) : Document::findOrFail($id);
        Gate::authorize('share', $model);

        $link = $model->shareLinks()
            ->where('visibility', ShareLink::VISIBILITY_PUBLIC)
            ->where('created_by', Auth::id())
            ->whereNotNull('password_hash')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if (! $link) {
            $link = new ShareLink(['created_by' => Auth::id(), 'visibility' => ShareLink::VISIBILITY_PUBLIC]);
            $model instanceof Folder ? $link->folder_id = $model->id : $link->document_id = $model->id;
            $password = $link->generatePassword();
            $link->save();

            $this->openShareLinks($key);
            $this->revealSharePassword($link, $password);
        }

        $this->dispatch('share-link-copied', url: route('share.show', $link->token), key: $key, created: $link->wasRecentlyCreated);
    }

    protected function revealSharePassword(ShareLink $link, string $password): void
    {
        $this->revealedShareLinkId = $link->id;
        $this->revealedSharePassword = $password;
    }

    /** Show a link's current password again, to whoever may manage the link. */
    public function showSharePassword(int $id): void
    {
        $link = ShareLink::findOrFail($id);
        $model = $link->document_id ? $link->document : $link->folder;
        abort_unless($model, 404);
        Gate::authorize('share', $model);

        $password = $link->currentPassword();
        abort_if($password === null, 404);

        $this->revealSharePassword($link, $password);
    }

    public function hideSharePassword(): void
    {
        $this->reset('revealedSharePassword', 'revealedShareLinkId');
    }

    /**
     * Give a link a new generated password, e.g. because the old one was lost. The old
     * password stops working, including for visitors who already entered it.
     */
    public function resetSharePassword(int $id): void
    {
        $link = ShareLink::findOrFail($id);
        $model = $link->document_id ? $link->document : $link->folder;
        abort_unless($model, 404);
        Gate::authorize('share', $model);

        $password = $link->generatePassword();
        $link->save();

        $this->revealSharePassword($link, $password);
        unset($this->shareLinksList);
    }

    public function openAccessHistory(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('organize', $document);

        $this->accessHistoryDocumentId = $id;
    }

    public function closeAccessHistory(): void
    {
        $this->accessHistoryDocumentId = null;
    }

    public function openShareLinks(string $key): void
    {
        [$type, $id] = explode('-', $key, 2);
        $model = $type === 'folder' ? Folder::findOrFail($id) : Document::findOrFail($id);
        Gate::authorize('share', $model);

        $this->shareLinksKey = $key;
        $this->reset('revealedSharePassword', 'revealedShareLinkId');
        $this->newSharePassword = '';
        $this->newShareExpiresAt = '';
        $this->newShareVisibility = ShareLink::VISIBILITY_PUBLIC;
        $this->newShareAuthorizedUserIds = [];
    }

    public function closeShareLinks(): void
    {
        $this->shareLinksKey = null;
        $this->reset('revealedSharePassword', 'revealedShareLinkId');
        $this->newSharePassword = '';
        $this->newShareExpiresAt = '';
        $this->newShareVisibility = ShareLink::VISIBILITY_PUBLIC;
        $this->newShareAuthorizedUserIds = [];
    }

    public function createShareLink(): void
    {
        $model = $this->shareLinksModel;
        abort_unless($model, 404);
        Gate::authorize('share', $model);

        $data = $this->validate([
            'newSharePassword' => ['nullable', 'string', 'min:8', 'max:100'],
            'newShareExpiresAt' => ['nullable', 'date', 'after:now'],
            'newShareVisibility' => ['required', Rule::in([ShareLink::VISIBILITY_PUBLIC, ShareLink::VISIBILITY_PRIVATE])],
            'newShareAuthorizedUserIds' => ['array'],
            'newShareAuthorizedUserIds.*' => ['integer', 'exists:users,id'],
        ]);

        $link = new ShareLink([
            'created_by' => Auth::id(),
            'expires_at' => $data['newShareExpiresAt'] ?: null,
            'visibility' => $data['newShareVisibility'],
        ]);

        if ($model instanceof Folder) {
            $link->folder_id = $model->id;
        } else {
            $link->document_id = $model->id;
        }

        $generatedPassword = null;

        if (filled($data['newSharePassword'])) {
            $link->setPassword($data['newSharePassword']);
        } elseif (! $link->isPrivate()) {
            $generatedPassword = $link->generatePassword();
        }

        $link->save();

        $this->reset('revealedSharePassword', 'revealedShareLinkId');

        if ($generatedPassword !== null) {
            $this->revealSharePassword($link, $generatedPassword);
        }

        if ($data['newShareVisibility'] === ShareLink::VISIBILITY_PRIVATE && filled($data['newShareAuthorizedUserIds'])) {
            $link->authorizedUsers()->sync($data['newShareAuthorizedUserIds']);
        }

        $this->newSharePassword = '';
        $this->newShareExpiresAt = '';
        $this->newShareVisibility = ShareLink::VISIBILITY_PUBLIC;
        $this->newShareAuthorizedUserIds = [];
        unset($this->shareLinksList);
    }

    public function revokeShareLink(int $id): void
    {
        $link = ShareLink::findOrFail($id);
        $model = $link->document_id ? $link->document : $link->folder;
        abort_unless($model, 404);
        Gate::authorize('share', $model);

        $link->delete();
        unset($this->shareLinksList);
    }

    /**
     * Bring back a version from the history, or resubmit a rejected one. Its content is
     * submitted as a new version, so it needs approval like any other.
     */
    public function restoreVersion(int $documentId, int $versionId): void
    {
        $document = Document::findOrFail($documentId);
        Gate::authorize('addVersion', $document);

        $version = DocumentVersion::where('document_id', $document->id)->findOrFail($versionId);
        // Versions from before every file had to be a PDF can be opened, but not used again.
        abort_if($version->isPending() || ! $version->isPdf(), 404);

        app(DocumentVersioning::class)->submit(
            $document,
            $version->path,
            $version->mime_type,
            $version->size,
            Auth::user(),
            $version->changeTypeWhenAddedAgain(),
            $version->isApproved() ? "Restored from version {$version->version_label}." : $version->change_notes,
        );

        DocumentActivity::create([
            'folder_id' => $document->folder_id,
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'action' => DocumentActivity::ACTION_VERSION_RESTORED,
            'user_id' => Auth::id(),
        ]);

        unset($this->versionHistoryDocument, $this->versionHistoryVersions, $this->documents, $this->items);
    }

    public function deleteDocument(int $id): void
    {
        $document = Document::findOrFail($id);

        Gate::authorize('delete', $document);

        DocumentActivity::create([
            'folder_id' => $document->folder_id,
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'action' => DocumentActivity::ACTION_DELETED,
            'user_id' => Auth::id(),
        ]);

        $document->update(['deleted_by' => Auth::id()]);
        $document->delete();

        unset($this->documents, $this->items);
    }

    /**
     * Let the owner (or an admin) send a rejected document back into the review queue.
     * A superadmin's own resubmission is auto-approved, matching upload behavior.
     */
    public function resubmitForReview(int $id): void
    {
        $document = Document::findOrFail($id);

        Gate::authorize('organize', $document);
        abort_unless($document->isRejected(), 404);

        $autoApproved = Auth::user()->isSuperAdmin();

        $document->update([
            'status' => $autoApproved ? Document::STATUS_APPROVED : Document::STATUS_PENDING,
            'approved_by' => null,
            'approved_at' => $autoApproved ? now() : null,
            'rejection_reason' => null,
        ]);

        DocumentActivity::create([
            'folder_id' => $document->folder_id,
            'document_id' => $document->id,
            'document_name' => $document->original_name,
            'action' => DocumentActivity::ACTION_RESUBMITTED,
            'user_id' => Auth::id(),
        ]);

        if (! $autoApproved) {
            app(DocumentVersioning::class)->notifyApprovers($document->fresh());
        }

        unset($this->documents, $this->items);
    }

    public function openFolderDetails(int $id): void
    {
        $folder = Folder::findOrFail($id);

        Gate::authorize('view', $folder);

        $this->folderDetailsId = $id;
    }

    public function closeFolderDetails(): void
    {
        $this->folderDetailsId = null;
    }

    public function openFolderSettings(int $id): void
    {
        $folder = Folder::findOrFail($id);

        Gate::authorize('manage', $folder);

        $this->managingFolderId = $id;
        $this->managingFolderTeamId = (string) $folder->team_id;
        $this->newPermissionUserId = '';
        $this->newPermissionTeamId = '';
        $this->newPermissionAccess = FolderPermission::ACCESS_EDITOR;
    }

    #[Computed]
    public function reviewPeriodFolder(): ?Folder
    {
        return $this->reviewPeriodFolderId ? Folder::find($this->reviewPeriodFolderId) : null;
    }

    public static function reviewPeriodLabel(?int $months): string
    {
        return $months === null ? 'No review dates' : 'Every '.(self::REVIEW_PERIODS[$months] ?? "{$months} months");
    }

    public function openReviewPeriod(int $id): void
    {
        $folder = Folder::findOrFail($id);
        Gate::authorize('setReviewPeriod', $folder);

        $this->reviewPeriodFolderId = $id;
        $this->reviewPeriod = $folder->parent_id === null ? (string) ($folder->review_months ?: '') : (string) $folder->review_months;
        unset($this->reviewPeriodFolder);
    }

    public function closeReviewPeriod(): void
    {
        $this->reset('reviewPeriodFolderId', 'reviewPeriod');
    }

    /**
     * Every department reviews its documents at its own pace, so that's set on its folder.
     */
    public function saveReviewPeriod(): void
    {
        $folder = Folder::findOrFail($this->reviewPeriodFolderId);
        Gate::authorize('setReviewPeriod', $folder);

        $this->validate(['reviewPeriod' => ['nullable', Rule::in([0, ...array_keys(self::REVIEW_PERIODS)])]], ['reviewPeriod.in' => 'Choose one from the list.']);

        $folder->update(['review_months' => $this->reviewPeriod === '' ? null : (int) $this->reviewPeriod]);

        $this->closeReviewPeriod();
        $this->documentControlChanged();
    }

    protected function documentControlChanged(): void
    {
        unset($this->currentFolder, $this->folders, $this->documents, $this->items, $this->menuItems, $this->documentsToRead);
    }

    /**
     * For admins: how many top-level folders still need a team.
     */
    #[Computed]
    public function foldersWithoutTeamCount(): int
    {
        return Auth::user()->isAdmin() ? Folder::withoutTeam()->count() : 0;
    }

    public function closeFolderSettings(): void
    {
        $this->managingFolderId = null;
    }

    /**
     * Choose which team a top-level folder belongs to, and with it everything inside.
     */
    public function saveFolderTeam(): void
    {
        $folder = Folder::findOrFail($this->managingFolderId);

        Gate::authorize('assignTeam', $folder);

        $data = $this->validate(['managingFolderTeamId' => ['nullable', 'exists:teams,id']], ['managingFolderTeamId.exists' => 'Choose a team from the list.']);

        $folder->update(['team_id' => $data['managingFolderTeamId'] ?: null]);

        unset($this->managingFolder, $this->managingFolderInheritsFrom, $this->folders, $this->documents, $this->items);
        $this->dispatch('folder-team-saved');
    }

    /**
     * Uploading and approving are for the folder's own team, so giving them to anybody else
     * on its access list would do nothing.
     */
    protected function onlyFolderTeamCanEdit(Folder $folder): string
    {
        $team = $folder->teamFolder()?->team;

        return $team
            ? "Only the {$team->name} team can upload or approve here. Others can be added as \"Can view\"."
            : 'This folder has no team yet, so people can only be added as "Can view". Ask an admin to choose its team.';
    }

    public function addFolderUser(): void
    {
        $folder = Folder::findOrFail($this->managingFolderId);

        Gate::authorize('manage', $folder);

        $data = $this->validate([
            'newPermissionUserId' => ['required'],
            'newPermissionAccess' => ['required', 'in:approver,editor,viewer'],
        ]);

        $user = User::findOrFail($data['newPermissionUserId']);

        if ($data['newPermissionAccess'] === FolderPermission::ACCESS_APPROVER && ! $user->isApprover()) {
            $this->addError('newPermissionUserId', 'Only people with the Approver or Admin role can be assigned as approvers.');

            return;
        }

        if ($data['newPermissionAccess'] !== FolderPermission::ACCESS_VIEWER && ! $user->isAdmin() && ! $folder->isInTeamOf($user)) {
            $this->addError('newPermissionUserId', $this->onlyFolderTeamCanEdit($folder));

            return;
        }

        $existing = FolderPermission::where('folder_id', $folder->id)->where('user_id', $user->id)->first();

        $permission = FolderPermission::updateOrCreate(
            ['folder_id' => $folder->id, 'user_id' => $user->id],
            ['access' => $data['newPermissionAccess']]
        );

        $this->logPermissionActivity($folder, 'user', $user->name, $data['newPermissionAccess'], $existing?->access);

        rescue(fn () => $user->notify(new FolderAccessGranted($folder, $permission)));

        $this->newPermissionUserId = '';
        unset($this->managingFolder, $this->managingFolderInheritsFrom, $this->folders, $this->items);
    }

    public function addFolderTeam(): void
    {
        $folder = Folder::findOrFail($this->managingFolderId);

        Gate::authorize('manage', $folder);

        $data = $this->validate([
            'newPermissionTeamId' => ['required'],
            'newPermissionAccess' => ['required', 'in:approver,editor,viewer'],
        ]);

        $team = Team::findOrFail($data['newPermissionTeamId']);

        if ($data['newPermissionAccess'] !== FolderPermission::ACCESS_VIEWER && $folder->teamFolder()?->team_id !== $team->id) {
            $this->addError('newPermissionTeamId', $this->onlyFolderTeamCanEdit($folder));

            return;
        }

        $existing = FolderPermission::where('folder_id', $folder->id)->where('team_id', $team->id)->first();

        $permission = FolderPermission::updateOrCreate(
            ['folder_id' => $folder->id, 'team_id' => $team->id],
            ['access' => $data['newPermissionAccess']]
        );

        $this->logPermissionActivity($folder, 'team', $team->name, $data['newPermissionAccess'], $existing?->access);

        $team->members->each(fn (User $member) => rescue(fn () => $member->notify(new FolderAccessGranted($folder, $permission))));

        $this->newPermissionTeamId = '';
        unset($this->managingFolder, $this->managingFolderInheritsFrom, $this->folders, $this->items);
    }

    public function removeFolderPermission(int $permissionId): void
    {
        $permission = FolderPermission::findOrFail($permissionId);
        $folder = Folder::findOrFail($permission->folder_id);

        Gate::authorize('manage', $folder);

        FolderPermissionActivity::create([
            'folder_id' => $folder->id,
            'subject_type' => $permission->isTeamGrant() ? 'team' : 'user',
            'subject_name' => $permission->subjectName(),
            'access' => $permission->access,
            'action' => FolderPermissionActivity::ACTION_REVOKED,
            'actor_id' => Auth::id(),
        ]);

        $permission->delete();
        unset($this->managingFolder, $this->managingFolderInheritsFrom, $this->folders, $this->items);
    }

    /**
     * Log a grant/change to the folder's access audit trail. Skipped if the subject
     * already had exactly this access level (no real change happened).
     */
    protected function logPermissionActivity(Folder $folder, string $subjectType, string $subjectName, string $newAccess, ?string $previousAccess): void
    {
        if ($previousAccess === $newAccess) {
            return;
        }

        FolderPermissionActivity::create([
            'folder_id' => $folder->id,
            'subject_type' => $subjectType,
            'subject_name' => $subjectName,
            'access' => $newAccess,
            'action' => $previousAccess === null ? FolderPermissionActivity::ACTION_GRANTED : FolderPermissionActivity::ACTION_CHANGED,
            'actor_id' => Auth::id(),
        ]);
    }

    public function render()
    {
        return view('livewire.drive.index');
    }
}
