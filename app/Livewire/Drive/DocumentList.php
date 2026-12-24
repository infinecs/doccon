<?php

namespace App\Livewire\Drive;

use App\Livewire\Drive\Concerns\ManagesDocumentControl;
use App\Models\Document;
use App\Models\DocumentAccess;
use App\Models\Team;
use App\Services\DocumentRegister;
use App\Services\Spreadsheet;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The master list: every controlled document this person may open, in one table.
 */
#[Layout('layouts.app')]
class DocumentList extends Component
{
    use ManagesDocumentControl, WithPagination;

    public const PER_PAGE = 50;

    public const FILTERS = [
        'in-use' => 'In use',
        'review' => 'Review due or overdue',
        'overdue' => 'Review overdue',
        'no-code' => 'Without a code',
        'obsolete' => 'Obsolete',
    ];

    #[Url]
    public string $show = 'in-use';

    #[Url]
    public string $team = '';

    #[Url]
    public string $search = '';

    public ?int $previewDocumentId = null;

    public function mount(): void
    {
        if (! isset(self::FILTERS[$this->show])) {
            $this->show = 'in-use';
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['show', 'team', 'search'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function teams(): Collection
    {
        return Team::orderBy('name')->get()->toBase();
    }

    #[Computed]
    public function documents(): Collection
    {
        $user = Auth::user();
        $register = app(DocumentRegister::class);
        $term = mb_strtolower(trim($this->search));

        return ($this->show === 'obsolete' ? $register->obsolete() : $register->inUse())
            ->filter(fn (Document $document) => match ($this->show) {
                'review' => $document->isReviewOverdue() || $document->isReviewDueSoon(),
                'overdue' => $document->isReviewOverdue(),
                'no-code' => $document->code === null,
                default => true,
            })
            ->when($this->team !== '', fn (Collection $documents) => $documents->filter(
                fn (Document $document) => (string) ($document->folder?->teamFolder()->team_id ?? 'none') === $this->team
            ))
            ->when($term !== '', fn (Collection $documents) => $documents->filter(
                fn (Document $document) => str_contains(mb_strtolower("{$document->code}\n{$document->title}\n{$document->original_name}"), $term)
            ))
            ->filter(fn (Document $document) => $user->can('view', $document))
            // Those without a code come last.
            ->sortBy(fn (Document $document) => ($document->code === null ? '1' : '0').mb_strtolower($document->code.' '.$document->displayTitle()), SORT_NATURAL)
            ->values();
    }

    #[Computed]
    public function page(): LengthAwarePaginator
    {
        $page = max(1, min($this->getPage(), (int) ceil($this->documents->count() / self::PER_PAGE)));

        return new LengthAwarePaginator($this->documents->forPage($page, self::PER_PAGE)->values(), $this->documents->count(), self::PER_PAGE, $page);
    }

    #[Computed]
    public function previewDocument(): ?Document
    {
        $document = $this->previewDocumentId ? Document::withoutContent()->find($this->previewDocumentId) : null;

        return $document && Gate::allows('view', $document) ? $document : null;
    }

    public function openPreview(int $id): void
    {
        $document = Document::findOrFail($id);
        Gate::authorize('view', $document);

        $this->previewDocumentId = $id;
        unset($this->previewDocument);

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
        unset($this->previewDocument);
    }

    public function export(): BinaryFileResponse
    {
        $obsolete = $this->show === 'obsolete';

        $columns = [
            'Code' => 16, 'Title' => 40, 'File name' => 36, 'Version' => 9, 'Team' => 20, 'Folder' => 36, 'Owner' => 22, 'Approved by' => 22, 'Approved on' => 14,
            ...($obsolete ? ['Obsolete since' => 14, 'Made obsolete by' => 22, 'Reason' => 40, 'Replaced by' => 36] : ['Next review' => 14, 'Review status' => 14]),
        ];

        $rows = $this->documents->map(fn (Document $document) => [
            $document->code,
            $document->displayTitle(),
            $document->original_name,
            $document->version_label,
            $document->folder?->teamFolder()?->team?->name,
            $document->folder ? implode(' / ', [...array_map(fn ($folder) => $folder->name, $document->folder->ancestors()), $document->folder->name]) : 'Drive',
            $document->user?->name,
            $document->approvedByName(),
            $document->approved_at,
            ...($obsolete ? [
                $document->obsolete_at,
                $document->obsoletedBy?->name,
                $document->obsolete_reason,
                $document->replacedBy ? trim("{$document->replacedBy->code} {$document->replacedBy->displayTitle()}") : null,
            ] : [
                $document->reviewDueAt(),
                match (true) {
                    $document->reviewDueAt() === null => 'No review date',
                    $document->isReviewOverdue() => 'Overdue',
                    $document->isReviewDueSoon() => 'Due soon',
                    default => 'OK',
                },
            ]),
        ]);

        return response()
            ->download(app(Spreadsheet::class)->write('Documents', $columns, $rows), ($obsolete ? 'obsolete-documents-' : 'document-list-').now()->format('Y-m-d').'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    protected function documentControlChanged(): void
    {
        unset($this->documents, $this->page, $this->previewDocument);
    }

    public function render()
    {
        return view('livewire.drive.document-list');
    }
}
