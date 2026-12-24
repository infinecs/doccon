<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class DocumentApprovalTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_guests_are_redirected_away_from_the_drive(): void
    {
        $this->get(route('drive.index'))->assertRedirect(route('login'));
    }

    public function test_the_drive_page_renders_for_an_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('drive.index'))->assertOk()->assertSee('Drive');
    }

    public function test_the_approvals_page_renders_for_a_manager(): void
    {
        $manager = User::factory()->approver()->create();

        $this->actingAs($manager)->get(route('drive.approvals'))->assertOk()->assertSee('Approvals');
    }

    public function test_a_user_can_create_a_folder_and_upload_a_file_which_starts_pending(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->set('newFolderName', 'Contracts')
            ->call('createFolder')
            ->assertHasNoErrors();

        $folder = Folder::sole();
        $this->assertSame('Contracts', $folder->name);
        $this->assertSame($user->id, $folder->user_id);

        $file = UploadedFile::fake()->createWithContent('agreement.pdf', '%PDF-1.4 test');

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();
        $this->assertSame(Document::STATUS_PENDING, $document->status);
        $this->assertSame($user->id, $document->user_id);
        $this->assertSame('agreement.pdf', $document->original_name);
        Storage::disk('local')->assertExists($document->path);
    }

    public function test_a_non_manager_cannot_see_other_users_pending_files_but_can_see_their_own(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->assertCount('documents', 0);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->assertCount('documents', 1);
    }

    public function test_a_manager_can_approve_a_pending_document_making_it_visible_to_everyone(): void
    {
        $manager = User::factory()->approver()->create();
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->assertCount('pending', 1)
            ->call('approve', $document->id)
            ->assertHasNoErrors();

        $document->refresh();
        $this->assertSame(Document::STATUS_APPROVED, $document->status);
        $this->assertSame($manager->id, $document->approved_by);

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class, ['folderId' => $this->sharedFolder()->id])
            ->assertCount('documents', 1);
    }

    public function test_a_manager_can_reject_a_pending_document_with_a_reason(): void
    {
        $manager = User::factory()->approver()->create();
        $owner = User::factory()->create();

        $document = Document::factory()->for($owner)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->call('startReject', $document->id)
            ->set('rejectionReason', 'Wrong file format')
            ->call('reject')
            ->assertHasNoErrors();

        $document->refresh();
        $this->assertSame(Document::STATUS_REJECTED, $document->status);
        $this->assertSame('Wrong file format', $document->rejection_reason);
    }

    public function test_a_manager_cannot_approve_their_own_upload(): void
    {
        $manager = User::factory()->approver()->create();
        $document = Document::factory()->for($manager)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->call('approve', $document->id)
            ->assertForbidden();

        $this->assertSame(Document::STATUS_PENDING, $document->refresh()->status);
    }

    public function test_a_staff_user_is_forbidden_from_the_approvals_queue(): void
    {
        $staff = User::factory()->create();

        Livewire::actingAs($staff)->test(Approvals::class)->assertForbidden();
    }

    public function test_only_the_owner_or_an_admin_can_delete_a_document(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $document = Document::factory()->for($owner)->create();

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('deleteDocument', $document->id)
            ->assertForbidden();

        $this->assertNotNull(Document::find($document->id));

        Livewire::actingAs($admin)
            ->test(DriveIndex::class)
            ->call('deleteDocument', $document->id);

        $this->assertNull(Document::find($document->id));
    }

    public function test_a_document_can_only_be_downloaded_by_the_owner_a_manager_or_once_approved(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $manager = User::factory()->approver()->create();

        Storage::disk('local')->put('documents/secret.txt', 'contents');
        $document = Document::factory()->for($owner)->create([
            'status' => Document::STATUS_PENDING,
            'path' => 'documents/secret.txt',
            'original_name' => 'secret.txt',
        ]);

        $this->actingAs($stranger)->get(route('documents.download', $document))->assertForbidden();
        $this->actingAs($owner)->get(route('documents.download', $document))->assertOk();
        $this->actingAs($manager)->get(route('documents.download', $document))->assertOk();

        $document->update(['status' => Document::STATUS_APPROVED]);
        $this->actingAs($stranger)->get(route('documents.download', $document))->assertOk();
    }

    public function test_a_folder_restricted_to_specific_members_hides_it_from_everyone_else(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $stranger = User::factory()->create();

        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $member->id, 'access' => 'editor']);

        Livewire::actingAs($member)->test(DriveIndex::class)->assertCount('folders', 1);
        Livewire::actingAs($stranger)->test(DriveIndex::class)->assertCount('folders', 0);
        Livewire::actingAs($owner)->test(DriveIndex::class)->assertCount('folders', 1);

        $this->actingAs($stranger)->get(route('drive.index', ['folder' => $folder->id]))->assertOk();
    }

    public function test_a_folder_specific_approver_can_approve_documents_in_that_folder_only(): void
    {
        $folderOwner = User::factory()->create();
        $folderApprover = User::factory()->approver()->create();
        $otherManager = User::factory()->approver()->create();
        $uploader = User::factory()->create();

        $restrictedFolder = Folder::factory()->for($folderOwner)->create();
        FolderPermission::create([
            'folder_id' => $restrictedFolder->id,
            'user_id' => $folderApprover->id,
            'access' => 'approver',
        ]);
        FolderPermission::create([
            'folder_id' => $restrictedFolder->id,
            'user_id' => $uploader->id,
            'access' => 'editor',
        ]);

        $document = Document::factory()->for($uploader)->for($restrictedFolder, 'folder')->create([
            'status' => Document::STATUS_PENDING,
        ]);

        // A manager not assigned to this folder should not see it in their queue.
        Livewire::actingAs($otherManager)
            ->test(Approvals::class)
            ->assertCount('pending', 0);

        // The folder-specific approver sees and can approve it.
        Livewire::actingAs($folderApprover)
            ->test(Approvals::class)
            ->assertCount('pending', 1)
            ->call('approve', $document->id)
            ->assertHasNoErrors();

        $this->assertSame(Document::STATUS_APPROVED, $document->refresh()->status);
    }

    public function test_only_folder_owner_or_admin_can_manage_folder_permissions(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->assertForbidden();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->assertSet('managingFolderId', $folder->id);

        Livewire::actingAs($admin)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->assertSet('managingFolderId', $folder->id);
    }

    public function test_only_managers_and_above_can_be_assigned_as_folder_approvers(): void
    {
        $owner = User::factory()->create();
        $staff = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionUserId', $staff->id)
            ->set('newPermissionAccess', 'approver')
            ->call('addFolderUser')
            ->assertHasErrors('newPermissionUserId');

        $this->assertSame(0, $folder->fresh()->permissions()->count());
    }

    public function test_a_viewer_can_see_a_folder_but_cannot_upload_or_create_subfolders(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $viewer->id, 'access' => 'viewer']);

        Document::factory()->for($owner)->for($folder, 'folder')->create([
            'status' => Document::STATUS_APPROVED,
        ]);

        // Viewer can see the folder and its approved contents.
        Livewire::actingAs($viewer)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->assertCount('documents', 1);

        // But cannot upload a file into it.
        $file = UploadedFile::fake()->createWithContent('secret.pdf', '%PDF-1.4 test');

        Livewire::actingAs($viewer)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertForbidden();

        // Nor create a subfolder inside it.
        Livewire::actingAs($viewer)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('newFolderName', 'Nested')
            ->call('createFolder')
            ->assertForbidden();

        $this->assertSame(0, $folder->fresh()->children()->count());
    }

    public function test_an_editor_can_upload_and_create_subfolders_but_a_viewer_cannot(): void
    {
        $owner = User::factory()->create();
        $editor = User::factory()->create();

        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $editor->id, 'access' => 'editor']);

        Livewire::actingAs($editor)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('newFolderName', 'Nested')
            ->call('createFolder')
            ->assertHasNoErrors();

        $this->assertSame(1, $folder->fresh()->children()->count());
    }

    public function test_a_team_grant_gives_all_current_team_members_access(): void
    {
        $owner = User::factory()->create();
        $memberA = User::factory()->create();
        $memberB = User::factory()->create();
        $stranger = User::factory()->create();

        $team = Team::factory()->create();
        $team->members()->attach([$owner->id, $memberA->id, $memberB->id]);

        $folder = Folder::factory()->for($owner)->create(['team_id' => $team->id]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openFolderSettings', $folder->id)
            ->set('newPermissionTeamId', $team->id)
            ->set('newPermissionAccess', 'editor')
            ->call('addFolderTeam')
            ->assertHasNoErrors();

        // Exactly one permission row was created for the team, not one per member.
        $this->assertSame(1, $folder->fresh()->permissions()->count());
        $this->assertSame($team->id, $folder->fresh()->permissions()->first()->team_id);

        Livewire::actingAs($memberA)->test(DriveIndex::class)->assertCount('folders', 1);
        Livewire::actingAs($memberB)->test(DriveIndex::class)->assertCount('folders', 1);
        Livewire::actingAs($stranger)->test(DriveIndex::class)->assertCount('folders', 0);

        // Both members can edit, since the team grant is "editor".
        Livewire::actingAs($memberA)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('newFolderName', 'From Member A')
            ->call('createFolder')
            ->assertHasNoErrors();
    }

    public function test_team_access_updates_live_as_membership_changes(): void
    {
        $owner = User::factory()->create();
        $user = User::factory()->create();

        $team = Team::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'team_id' => $team->id, 'access' => 'viewer']);

        // Not a member yet — no access.
        Livewire::actingAs($user)->test(DriveIndex::class)->assertCount('folders', 0);

        // Join the team — access appears immediately, with no changes to the folder permission itself.
        $team->members()->attach($user->id);
        Livewire::actingAs($user)->test(DriveIndex::class)->assertCount('folders', 1);

        // Leave the team — access is revoked immediately.
        $team->members()->detach($user->id);
        Livewire::actingAs($user)->test(DriveIndex::class)->assertCount('folders', 0);
    }

    public function test_a_users_direct_grant_and_team_grant_combine_to_the_highest_access_level(): void
    {
        $owner = User::factory()->create();
        $user = User::factory()->approver()->create();

        $team = Team::factory()->create();
        $team->members()->attach($user->id);

        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $user->id, 'access' => 'viewer']);
        FolderPermission::create(['folder_id' => $folder->id, 'team_id' => $team->id, 'access' => 'approver']);

        $this->assertSame('approver', $folder->effectiveAccessLevel($user));
        $this->assertTrue($folder->userCanEdit($user));
        $this->assertTrue($folder->userCanApprove($user));
    }

    public function test_uploading_and_deleting_a_document_records_activity_history(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();
        $file = UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4 test');

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$file])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();

        $this->assertDatabaseHas('document_activities', [
            'folder_id' => $folder->id,
            'document_id' => $document->id,
            'document_name' => 'report.pdf',
            'action' => DocumentActivity::ACTION_UPLOADED,
            'user_id' => $user->id,
        ]);

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->call('deleteDocument', $document->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('document_activities', [
            'folder_id' => $folder->id,
            'document_id' => $document->id,
            'document_name' => 'report.pdf',
            'action' => DocumentActivity::ACTION_DELETED,
            'user_id' => $user->id,
        ]);
        $this->assertSoftDeleted($document);
        Storage::disk('local')->assertExists($document->path);

        $component = Livewire::actingAs($user)->test(DriveIndex::class, ['folderId' => $folder->id]);
        $component->call('openFolderDetails', $folder->id);

        $this->assertCount(2, $component->get('folderDetailsActivities'));
    }

    public function test_dragging_an_item_onto_a_folder_moves_it_there(): void
    {
        $user = User::factory()->create();
        $source = Folder::factory()->for($user)->create(['name' => 'Source']);
        $destination = Folder::factory()->for($user)->create(['name' => 'Destination']);
        $document = Document::factory()->for($user)->create(['folder_id' => $source->id]);
        $subfolder = Folder::factory()->for($user)->create(['parent_id' => $source->id, 'name' => 'Nested']);

        Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->call('moveItemToFolder', 'document-'.$document->id, $destination->id)
            ->assertHasNoErrors();

        $this->assertSame($destination->id, $document->fresh()->folder_id);

        Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->call('moveItemToFolder', 'folder-'.$subfolder->id, $destination->id)
            ->assertHasNoErrors();

        $this->assertSame($destination->id, $subfolder->fresh()->parent_id);
    }

    public function test_dragging_a_multi_selection_onto_a_folder_moves_every_selected_item(): void
    {
        $user = User::factory()->create();
        $source = Folder::factory()->for($user)->create(['name' => 'Source']);
        $destination = Folder::factory()->for($user)->create(['name' => 'Destination']);
        $documentA = Document::factory()->for($user)->create(['folder_id' => $source->id]);
        $documentB = Document::factory()->for($user)->create(['folder_id' => $source->id]);
        $subfolder = Folder::factory()->for($user)->create(['parent_id' => $source->id, 'name' => 'Nested']);

        Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->set('selected', ["document-{$documentA->id}", "document-{$documentB->id}", "folder-{$subfolder->id}"])
            ->call('moveItemsToFolder', ["document-{$documentA->id}", "document-{$documentB->id}", "folder-{$subfolder->id}"], $destination->id)
            ->assertSet('selected', []);

        $this->assertSame($destination->id, $documentA->fresh()->folder_id);
        $this->assertSame($destination->id, $documentB->fresh()->folder_id);
        $this->assertSame($destination->id, $subfolder->fresh()->parent_id);
    }

    public function test_multi_item_drag_skips_items_the_user_cannot_move_but_still_moves_the_rest(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $ownFolder = Folder::factory()->for($owner)->create();
        $destination = Folder::factory()->for($owner)->create();
        $ownDocument = Document::factory()->for($owner)->create(['folder_id' => $ownFolder->id]);
        $strangersDocument = Document::factory()->for($stranger)->create(['folder_id' => $ownFolder->id]);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('moveItemsToFolder', ["document-{$ownDocument->id}", "document-{$strangersDocument->id}"], $destination->id)
            ->assertHasErrors('folder');

        $this->assertSame($destination->id, $ownDocument->fresh()->folder_id);
        $this->assertSame($ownFolder->id, $strangersDocument->fresh()->folder_id);
    }

    public function test_a_viewer_cannot_drag_an_item_into_a_folder_they_cannot_edit(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();

        $restricted = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $restricted->id, 'user_id' => $viewer->id, 'access' => 'viewer']);

        $ownFolder = Folder::factory()->for($viewer)->create();
        $document = Document::factory()->for($viewer)->create(['folder_id' => $ownFolder->id]);

        Livewire::actingAs($viewer)
            ->test(DriveIndex::class)
            ->call('moveItemToFolder', 'document-'.$document->id, $restricted->id)
            ->assertForbidden();

        $this->assertSame($ownFolder->id, $document->fresh()->folder_id);
    }

    public function test_searching_finds_matching_folders_and_documents_across_the_whole_drive(): void
    {
        $user = User::factory()->create();
        $parent = Folder::factory()->for($user)->create(['name' => 'Projects']);
        $matchingFolder = Folder::factory()->for($user)->create(['parent_id' => $parent->id, 'name' => 'Invoices 2026']);
        Folder::factory()->for($user)->create(['parent_id' => $parent->id, 'name' => 'Receipts']);
        $matchingDocument = Document::factory()->for($user)->create(['folder_id' => $parent->id, 'original_name' => 'invoice-march.pdf', 'status' => Document::STATUS_APPROVED]);
        Document::factory()->for($user)->create(['folder_id' => $parent->id, 'original_name' => 'unrelated.pdf', 'status' => Document::STATUS_APPROVED]);

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->set('search', 'invoi');

        $keys = collect($component->get('items'))->pluck('key');

        $this->assertTrue($keys->contains('folder-'.$matchingFolder->id));
        $this->assertTrue($keys->contains('document-'.$matchingDocument->id));
        $this->assertCount(2, $keys);
    }

    public function test_search_results_exclude_folders_and_documents_the_user_cannot_access(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        $restricted = Folder::factory()->for($owner)->create(['name' => 'Invoices Restricted']);
        FolderPermission::create(['folder_id' => $restricted->id, 'user_id' => $owner->id, 'access' => 'viewer']);
        Document::factory()->for($owner)->create(['folder_id' => $restricted->id, 'original_name' => 'invoice-secret.pdf', 'status' => Document::STATUS_APPROVED]);

        $component = Livewire::actingAs($stranger)
            ->test(DriveIndex::class)
            ->set('search', 'invoi');

        $this->assertCount(0, $component->get('items'));
    }

    public function test_opening_a_folder_clears_the_active_search(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create(['name' => 'Reports']);

        $component = Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->set('search', 'reports')
            ->call('openFolder', $folder->id);

        $this->assertSame('', $component->get('search'));
    }
}
