<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\FolderPermissionActivity;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class PermissionAuditLogTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    public function test_granting_a_user_access_logs_a_granted_entry(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $grantee = User::factory()->create(['name' => 'Jane Doe']);
        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionUserId', $grantee->id)
            ->set('newPermissionAccess', 'viewer')
            ->call('addFolderUser')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('folder_permission_activities', [
            'folder_id' => $folder->id,
            'subject_type' => 'user',
            'subject_name' => 'Jane Doe',
            'access' => 'viewer',
            'action' => FolderPermissionActivity::ACTION_GRANTED,
            'actor_id' => $owner->id,
        ]);
    }

    public function test_changing_a_users_access_level_logs_a_changed_entry_not_another_grant(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $grantee = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $grantee->id, 'access' => 'viewer']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionUserId', $grantee->id)
            ->set('newPermissionAccess', 'editor')
            ->call('addFolderUser')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('folder_permission_activities', [
            'folder_id' => $folder->id,
            'access' => 'editor',
            'action' => FolderPermissionActivity::ACTION_CHANGED,
        ]);
        $this->assertSame(1, FolderPermissionActivity::count());
    }

    public function test_resubmitting_the_same_access_level_does_not_log_anything(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $grantee = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $grantee->id, 'access' => 'viewer']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionUserId', $grantee->id)
            ->set('newPermissionAccess', 'viewer')
            ->call('addFolderUser')
            ->assertHasNoErrors();

        $this->assertSame(0, FolderPermissionActivity::count());
    }

    public function test_granting_a_team_access_logs_the_teams_name(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $team = Team::factory()->create(['name' => 'Finance']);
        $team->members()->attach($owner);
        $folder = Folder::factory()->for($owner)->create(['team_id' => $team->id]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionTeamId', $team->id)
            ->set('newPermissionAccess', 'editor')
            ->call('addFolderTeam')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('folder_permission_activities', [
            'folder_id' => $folder->id,
            'subject_type' => 'team',
            'subject_name' => 'Finance',
            'access' => 'editor',
            'action' => FolderPermissionActivity::ACTION_GRANTED,
        ]);
    }

    public function test_removing_a_permission_logs_a_revoked_entry(): void
    {
        $owner = User::factory()->create();
        $grantee = User::factory()->create(['name' => 'John Smith']);
        $folder = Folder::factory()->for($owner)->create();
        $permission = FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $grantee->id, 'access' => 'viewer']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('removeFolderPermission', $permission->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('folder_permission_activities', [
            'folder_id' => $folder->id,
            'subject_name' => 'John Smith',
            'action' => FolderPermissionActivity::ACTION_REVOKED,
        ]);
    }

    public function test_the_folder_details_modal_exposes_the_permission_activity_history(): void
    {
        $owner = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermissionActivity::create([
            'folder_id' => $folder->id,
            'subject_type' => 'user',
            'subject_name' => 'Jane Doe',
            'access' => 'viewer',
            'action' => FolderPermissionActivity::ACTION_GRANTED,
            'actor_id' => $owner->id,
        ]);

        $component = Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openFolderDetails', $folder->id);

        $this->assertCount(1, $component->get('folderDetailsPermissionActivities'));
    }
}
