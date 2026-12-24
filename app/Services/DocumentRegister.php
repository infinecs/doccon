<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Folder;
use App\Models\Team;
use Illuminate\Support\Collection;

/**
 * Looks across every folder at once, for the document list, the dashboard and reminders.
 */
class DocumentRegister
{
    /** @var Collection<int, Folder>|null */
    protected ?Collection $folders = null;

    /**
     * The documents people should be using.
     *
     * @return Collection<int, Document>
     */
    public function inUse(): Collection
    {
        return $this->withFolders(Document::query()->withoutContent()->published()->with(['approver', 'user', 'versionUploader'])->get());
    }

    /**
     * @return Collection<int, Document>
     */
    public function obsolete(): Collection
    {
        return $this->withFolders(Document::query()->withoutContent()->whereNotNull('obsolete_at')->with(['approver', 'user', 'versionUploader', 'obsoletedBy', 'replacedBy'])->get());
    }

    /**
     * Give each document its folder, sharing one copy of every folder and team, so that
     * asking hundreds of documents about access or review dates takes few queries.
     *
     * @param  Collection<int, Document>  $documents
     * @return Collection<int, Document>
     */
    public function withFolders(Collection $documents): Collection
    {
        return $documents->each(fn (Document $document) => $document->setRelation('folder', $this->folders()->get($document->folder_id)))->toBase();
    }

    /**
     * Top-level folders that no team owns yet.
     *
     * @return Collection<int, Folder>
     */
    public function foldersWithoutTeam(): Collection
    {
        return Folder::query()->withoutTeam()->withCount('documents', 'children')->orderBy('name')->get()->toBase();
    }

    /**
     * @return Collection<int, Folder>
     */
    protected function folders(): Collection
    {
        if ($this->folders === null) {
            $teams = Team::all()->keyBy('id');
            $this->folders = Folder::all()->keyBy('id')->toBase();

            $this->folders->each(fn (Folder $folder) => $folder
                ->setRelation('parent', $this->folders->get($folder->parent_id))
                ->setRelation('team', $teams->get($folder->team_id)));
        }

        return $this->folders;
    }
}
