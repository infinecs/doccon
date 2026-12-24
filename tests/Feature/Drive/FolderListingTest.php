<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class FolderListingTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_opening_a_folder_takes_the_same_number_of_queries_however_many_files_it_has(): void
    {
        $owner = User::factory()->create();
        $restricted = Folder::factory()->for($owner)->create();
        $folder = Folder::factory()->for($owner)->create(['parent_id' => $restricted->id]);

        foreach (['approver' => User::factory()->approver()->create(), 'viewer' => User::factory()->create()] as $access => $user) {
            FolderPermission::create(['folder_id' => $restricted->id, 'user_id' => $user->id, 'access' => $access]);

            $few = $this->queriesToOpen($folder, $user, 3);
            $many = $this->queriesToOpen($folder, $user, 25);

            $this->assertSame($few, $many, "Opening a folder as {$access}");
        }
    }

    protected function queriesToOpen(Folder $folder, User $user, int $files): int
    {
        Document::query()->forceDelete();
        Document::factory()->count($files)->for($folder->user)->create(['folder_id' => $folder->id, 'status' => Document::STATUS_APPROVED]);

        $drive = Livewire::actingAs($user)->test(DriveIndex::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $drive->call('openFolder', $folder->id);
        DB::disableQueryLog();

        $this->assertCount($files, $drive->get('menuItems'));

        return count(DB::getQueryLog());
    }

    public function test_access_answers_are_dropped_when_an_access_list_or_folder_changes(): void
    {
        $user = User::factory()->create();
        $parent = Folder::factory()->create();
        $folder = Folder::factory()->create(['parent_id' => $parent->id]);

        $this->assertTrue($folder->userCanEdit($user));

        $permission = FolderPermission::create(['folder_id' => $parent->id, 'user_id' => $user->id, 'access' => 'viewer']);
        $this->assertFalse($folder->userCanEdit($user));

        $permission->update(['access' => 'editor']);
        $this->assertTrue($folder->userCanEdit($user));

        $permission->update(['user_id' => User::factory()->create()->id]);
        $this->assertFalse($folder->userHasAccess($user));

        $folder->update(['parent_id' => null]);
        $this->assertTrue($folder->userHasAccess($user));

        $folder->update(['parent_id' => $parent->id]);
        $this->assertFalse($folder->userHasAccess($user));

        $permission->delete();
        $this->assertTrue($folder->userHasAccess($user));
    }
}
