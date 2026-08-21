<?php

namespace Tests\Feature\Drive;

use App\Livewire\Drive\Index as DriveIndex;
use App\Models\Document;
use App\Models\DocumentActivity;
use App\Models\Folder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentVersioningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_uploading_a_file_with_the_same_name_creates_a_new_version_instead_of_a_duplicate(): void
    {
        $user = User::factory()->create();
        $folder = Folder::factory()->for($user)->create();

        $original = UploadedFile::fake()->create('report.pdf', 100, 'application/pdf');

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$original])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $document = Document::sole();
        $originalPath = $document->path;
        $document->update(['status' => Document::STATUS_APPROVED]);

        $newVersion = UploadedFile::fake()->create('report.pdf', 200, 'application/pdf');

        Livewire::actingAs($user)
            ->test(DriveIndex::class, ['folderId' => $folder->id])
            ->set('uploads', [$newVersion])
            ->call('uploadFiles')
            ->assertHasNoErrors();

        $this->assertSame(1, Document::count());

        $document->refresh();
        $this->assertSame(2, $document->current_version);
        $this->assertSame(Document::STATUS_PENDING, $document->status);
        $this->assertNotSame($originalPath, $document->path);

        $this->assertDatabaseHas('document_versions', [
            'document_id' => $document->id,
            'version_number' => 1,
            'path' => $originalPath,
        ]);

        Storage::disk('local')->assertExists($originalPath);
        Storage::disk('local')->assertExists($document->path);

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
        \App\Models\FolderPermission::create(['folder_id' => $folder->id, 'user_id' => $viewer->id, 'access' => 'viewer']);
        Document::factory()->for($owner)->create(['folder_id' => $folder->id, 'original_name' => 'report.pdf']);

        $upload = UploadedFile::fake()->create('report.pdf', 100, 'application/pdf');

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
            ->test(\App\Livewire\Drive\Trash::class)
            ->call('permanentlyDeleteDocument', $document->id)
            ->assertHasNoErrors();

        Storage::disk('local')->assertMissing('documents/current.pdf');
        Storage::disk('local')->assertMissing('documents/old.pdf');
        $this->assertDatabaseMissing('document_versions', ['document_id' => $document->id]);
    }
}
