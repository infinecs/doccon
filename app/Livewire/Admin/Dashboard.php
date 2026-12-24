<?php

namespace App\Livewire\Admin;

use App\Models\Document;
use App\Models\Folder;
use App\Models\Team;
use App\Models\User;
use App\Services\DocumentRegister;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Dashboard extends Component
{
    /** @var array<int, string> The team picked for each folder that has none, by folder ID. */
    public array $folderTeam = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    #[Computed]
    public function inUse(): Collection
    {
        return app(DocumentRegister::class)->inUse();
    }

    #[Computed]
    public function pending(): Collection
    {
        return app(DocumentRegister::class)->withFolders(Document::query()->withoutContent()->awaitingReview()->get());
    }

    /**
     * Who still has to read what: a row for each document somebody hasn't confirmed yet.
     *
     * @return Collection<int, array{document: Document, readers: Collection<int, User>}>
     */
    #[Computed]
    public function unread(): Collection
    {
        $asked = Document::query()->published()->has('readRequests')->pluck('id');

        return $this->inUse
            ->whereIn('id', $asked)
            ->map(fn (Document $document) => ['document' => $document, 'readers' => $document->readersWaiting()])
            ->filter(fn (array $row) => $row['readers']->isNotEmpty())
            ->values();
    }

    #[Computed]
    public function foldersWithoutTeam(): Collection
    {
        return app(DocumentRegister::class)->foldersWithoutTeam();
    }

    #[Computed]
    public function teams(): Collection
    {
        return Team::with('members:id')->orderBy('name')->get()->toBase();
    }

    /**
     * One row for each team, then one for whatever belongs to none, if there is anything.
     */
    #[Computed]
    public function rows(): Collection
    {
        $teamOf = fn (Document $document) => $document->folder?->teamFolder()?->team_id ?? 0;
        $inUse = $this->inUse->groupBy($teamOf);
        $pending = $this->pending->countBy($teamOf);

        $counts = fn (int $id) => [
            'in_use' => $inUse->get($id)?->count() ?? 0,
            'pending' => $pending->get($id, 0),
            'overdue' => $inUse->get($id)?->filter->isReviewOverdue()->count() ?? 0,
            'due_soon' => $inUse->get($id)?->filter->isReviewDueSoon()->count() ?? 0,
        ];

        $rows = $this->teams->map(function (Team $team) use ($counts) {
            $members = $team->members->pluck('id');

            return ['key' => (string) $team->id, 'name' => $team->name, ...$counts($team->id),
                'unread' => $this->unread->filter(fn (array $row) => $row['readers']->pluck('id')->intersect($members)->isNotEmpty())->count()];
        });

        $none = $counts(0);

        return array_sum($none) > 0 ? $rows->push(['key' => 'none', 'name' => 'No team', ...$none, 'unread' => null]) : $rows;
    }

    public function assignTeam(int $folderId): void
    {
        $folder = Folder::findOrFail($folderId);
        Gate::authorize('assignTeam', $folder);

        $this->validate(
            ["folderTeam.{$folderId}" => ['required', 'exists:teams,id']],
            ["folderTeam.{$folderId}.*" => 'Choose a team first.'],
        );

        $folder->update(['team_id' => $this->folderTeam[$folderId]]);

        unset($this->folderTeam[$folderId], $this->foldersWithoutTeam, $this->inUse, $this->pending, $this->unread, $this->rows);
    }

    public function render()
    {
        return view('livewire.admin.dashboard');
    }
}
