<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Livewire\Drive\Trash;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\DocumentVersion;
use App\Models\Folder;
use App\Models\FolderPermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\EveryoneSharesATeam;
use Tests\TestCase;

class DocumentVersioningTest extends TestCase
{
    use EveryoneSharesATeam, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_uploading_a_file_with_the_same_name_creates_a_new_version_instead_of_a_duplicate(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();

        $original = UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4 test');

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$original])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();
        $originalPath = $document->path;
        $document->update(['status' => Document::STATUS_APPROVED]);

        $newVersion = UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4 test');

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$newVersion])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $this->assertSame(1, Document::count());

        $document->refresh();
        $this->assertSame(1, $document->current_version);
        $this->assertSame(Document::STATUS_APPROVED, $document->status);
        $this->assertSame($originalPath, $document->path);

        $version = $document->versions()->sole();
        $this->assertSame(2, $version->version_number);
        $this->assertSame(DocumentVersion::STATUS_PENDING, $version->status);
        $this->assertNotSame($originalPath, $version->path);

        Storage::disk('local')->assertExists([$originalPath, $version->path]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'action' => DocumentActivity::ACTION_VERSIONED,
        ]);
    }

    public function test_restoring_an_older_version_archives_the_current_content_first(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();
        $document = Document::factory()->for($user)->create(['folder_id' => $folder->id, 'path' => 'documents/v2.pdf', 'current_version' => 2]);
        Storage::disk('local')->put('documents/v1.pdf', 'old contents');
        Storage::disk('local')->put('documents/v2.pdf', 'new contents');

        $version = $document->versions()->create([
            'version_number' => 1,
            'path' => 'documents/v1.pdf',
            'mime_type' => 'application/pdf',
            'size' => 12,
            'uploaded_by' => $user->id,
        ]);

        Livewire::actingAs($user)
            ->test(DriveIndex::class)
            ->call('restoreVersion', $document->id, $version->id)
            ->assertHasNoErrors();

        $document->refresh();
        $this->assertSame('documents/v1.pdf', $document->path);
        $this->assertSame(3, $document->current_version);

        $this->assertDatabaseHas('document_versions', [
            'document_id' => $document->id,
            'version_number' => 2,
            'path' => 'documents/v2.pdf',
        ]);

        $this->assertDatabaseHas('document_activities', [
            'document_id' => $document->id,
            'action' => DocumentActivity::ACTION_VERSION_RESTORED,
        ]);
    }

    public function test_a_viewer_cannot_supersede_a_document_via_upload_without_edit_access(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $folder = Folder::factory()->for($owner)->create();
        FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $viewer->id, 'access' => 'viewer']);
        Document::factory()->for($owner)->create(['folder_id' => $folder->id, 'original_name' => 'report.pdf']);

        $upload = UploadedFile::fake()->createWithContent('report.pdf', '%PDF-1.4 test');

        Livewire::actingAs($viewer)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$upload])
            ->call('uploadFiles')
            ->assertForbidden();

        $this->assertSame(1, Document::count());
    }

    public function test_permanently_deleting_a_document_also_removes_its_archived_version_files(): void
    {
        $user = User::factory()->create();
        Storage::disk('local')->put('documents/current.pdf', 'current');
        Storage::disk('local')->put('documents/old.pdf', 'old');
        $document = Document::factory()->for($user)->create(['path' => 'documents/current.pdf']);
        $document->versions()->create([
            'version_number' => 1,
            'path' => 'documents/old.pdf',
            'mime_type' => 'application/pdf',
            'size' => 3,
            'uploaded_by' => $user->id,
        ]);
        $document->update(['deleted_by' => $user->id]);
        $document->delete();

        Livewire::actingAs($user)
            ->test(Trash::class)
            ->call('permanentlyDeleteDocument', $document->id)
            ->assertHasNoErrors();

        Storage::disk('local')->assertMissing('documents/current.pdf');
        Storage::disk('local')->assertMissing('documents/old.pdf');
        $this->assertDatabaseMissing('document_versions', ['document_id' => $document->id]);
    }

    public function test_add_new_version_submits_the_chosen_file_whatever_its_called_and_keeps_the_documents_name(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['original_name' => 'Procedure.pdf', 'path' => 'documents/v1.pdf', 'status' => Document::STATUS_APPROVED]);
        Storage::disk('local')->put('documents/v1.pdf', 'old contents');

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->assertSee('Add new version')
            ->call('openNewVersion', $document->id)
            ->assertSee('becomes V1.1')
            ->assertSee('becomes V2')
            ->assertSee('Everyone keeps using version 1 until the new one is approved')
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('procedure final rev 01.PDF', '%PDF-1.4 test'))
            ->call('saveNewVersion')
            ->assertHasNoErrors()
            ->assertSet('newVersionDocumentId', null);

        $document->refresh();
        $this->assertSame(1, Document::count());
        $this->assertSame('Procedure.pdf', $document->original_name);
        $this->assertSame('documents/v1.pdf', $document->path);
        $this->assertSame(2, $document->pendingVersion->version_number);
        Storage::disk('local')->assertExists(['documents/v1.pdf', $document->pendingVersion->path]);
    }

    public function test_a_super_admins_new_version_is_approved_straight_away(): void
    {
        $superadmin = User::factory()->superadmin()->create();
        $document = Document::factory()->for($superadmin)->create(['original_name' => 'Procedure.pdf', 'status' => Document::STATUS_APPROVED]);

        Livewire::actingAs($superadmin)
            ->test(DriveIndex::class)
            ->call('openNewVersion', $document->id)
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('new.pdf', '%PDF-1.4 test'))
            ->call('saveNewVersion')
            ->assertHasNoErrors();

        $this->assertSame(2, $document->fresh()->current_version);
        $this->assertTrue($document->fresh()->isApproved());
    }

    public function test_a_new_version_must_be_chosen_and_be_a_pdf(): void
    {
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->create(['original_name' => 'Procedure.docx']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class)
            ->call('openNewVersion', $document->id)
            ->call('saveNewVersion')
            ->assertHasErrors('newVersionFile')
            ->set('newVersionFile', UploadedFile::fake()->createWithContent('Procedure.docx', 'x'))
            ->call('saveNewVersion')
            ->assertHasErrors('newVersionFile')
            ->assertSee('Save it as a PDF first');

        $this->assertSame(1, $document->fresh()->current_version);
        $this->assertDatabaseCount('document_versions', 0);
    }

    public function test_only_the_owner_or_an_admin_with_edit_access_can_add_a_version(): void
    {
        $owner = User::factory()->create();
        $folder = Folder::factory()->create();
        $document = Document::factory()->for($owner)->create(['folder_id' => $folder->id, 'original_name' => 'Procedure.pdf', 'status' => Document::STATUS_APPROVED]);

        $drive = Livewire::actingAs(User::factory()->create())
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->assertSee('Procedure.pdf');

        $this->assertNotContains('addVersion', $drive->get('menuItems')["document-{$document->id}"]['can']);
        $drive->call('openNewVersion', $document->id)->assertForbidden();

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->call('openNewVersion', $document->id)
            ->assertOk();

        // The owner's access to the folder was since reduced to view-only.
        $folder->permissions()->create(['user_id' => $owner->id, 'access' => 'viewer']);

        Livewire::actingAs($owner)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->call('openNewVersion', $document->id)
            ->assertForbidden();
    }
}
