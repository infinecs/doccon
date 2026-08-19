<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Approvals;
use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentApprovalTest extends TestCase
{
    use RefreshDatabase;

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
        $manager = User::factory()->manager()->create();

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

        $file = UploadedFile::fake()->create('agreement.pdf', 100, 'application/pdf');

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$file])
            ->call('upload')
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
            ->test(DriveIndex::class)
            ->assertCount('documents', 0);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->assertCount('documents', 1);
    }

    public function test_a_manager_can_approve_a_pending_document_making_it_visible_to_everyone(): void
    {
        $manager = User::factory()->manager()->create();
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
            ->test(DriveIndex::class)
            ->assertCount('documents', 1);
    }

    public function test_a_manager_can_reject_a_pending_document_with_a_reason(): void
    {
        $manager = User::factory()->manager()->create();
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
        $manager = User::factory()->manager()->create();
        $document = Document::factory()->for($manager)->create(['status' => Document::STATUS_PENDING]);

        Livewire::actingAs($manager)
            ->test(Approvals::class)
            ->call('approve', $document->id)
            ->assertForbidden();

        $this->assertSame(Document::STATUS_PENDING, $document->refresh()->status);
    }

    public function test_a_staff_user_is_forbidden_from_the_approvals_queue(): void
    {
        $staff = User::factory()->staff()->create();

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
        $manager = User::factory()->manager()->create();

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
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $member->id, 'access' => 'member']);

        Livewire::actingAs($member)->test(DriveIndex::class)->assertCount('folders', 1);
        Livewire::actingAs($stranger)->test(DriveIndex::class)->assertCount('folders', 0);
        Livewire::actingAs($owner)->test(DriveIndex::class)->assertCount('folders', 1);

        $this->actingAs($stranger)->get(route('drive.index', ['folder' => $folder->id]))->assertOk();
    }

    public function test_a_folder_specific_approver_can_approve_documents_in_that_folder_only(): void
    {
        $folderOwner = User::factory()->create();
        $folderApprover = User::factory()->manager()->create();
        $otherManager = User::factory()->manager()->create();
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
            'access' => 'member',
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
        $staff = User::factory()->staff()->create();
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
}
