<?php

namespace Tests\Concerns;

use App\Models\Document;
use App\Models\Folder;
use App\Models\Team;
use App\Models\User;

/**
 * For tests about something other than teams: puts everybody in one team that owns every
 * top-level folder, and files made without a folder go in sharedFolder(). What differs
 * between teams is covered by TeamRulesTest.
 */
trait EveryoneSharesATeam
{
    protected ?Team $sharedTeam = null;

    protected ?Folder $sharedFolder = null;

    protected function setUpEveryoneSharesATeam(): void
    {
        User::created(fn (User $user) => $this->sharedTeam()->members()->attach($user));

        Folder::creating(function (Folder $folder) {
            if ($folder->parent_id === null) {
                $folder->team_id ??= $this->sharedTeam()->id;
            }
        });

        Document::creating(function (Document $document) {
            $document->folder_id ??= $this->sharedFolder()->id;
        });
    }

    protected function sharedTeam(): Team
    {
        return $this->sharedTeam ??= Team::create(['name' => 'Everyone']);
    }

    /**
     * Owned by somebody who's in none of the tests.
     */
    protected function sharedFolder(): Folder
    {
        return $this->sharedFolder ??= Folder::factory()->create(['name' => 'Shared folder']);
    }
}
